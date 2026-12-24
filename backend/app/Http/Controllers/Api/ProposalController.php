<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\Proposal;
use App\Models\ProposalApproval;
use App\Models\ProposalIndustryEvent;
use App\Models\ActivityLog;
use App\Models\User;
use App\Models\StudentProfile;
use App\Services\Messaging\RelationshipLifecycleService;
use App\Support\ActivityLogger;
use App\Support\InternalNotificationWriter;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ProposalController extends Controller
{
    /**
     * بررسی دسترسی دانشجو
     */
    private function ensureStudent(Request $request): void
    {
        if (!$request->user() || !$request->user()->hasRole('student')) {
            abort(403, 'فقط دانشجو به این بخش دسترسی دارد.');
        }
    }

    /**
     * قوانین اعتبارسنجی اطلاعات پروپوزال
     */
    private function validateProposal(Request $request): array
    {
        return $request->validate([
            'academic_semester' => ['required', 'integer', 'in:1,2'],
            'academic_year' => ['required', 'integer', 'min:1300', 'max:1500'],
            'title' => [
                'required',
                'string',
                'max:255',
            ],

            'short_description' => [
                'required',
                'string',
                'min:2',
                'max:5000',
            ],

            'objectives' => [
                'required',
                'string',
                'min:2',
                'max:5000',
            ],

            'project_description' => [
                'required',
                'string',
                'min:100',
                'max:2720',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (!is_string($value)) {
                        return;
                    }
                    if (mb_strlen(trim($value)) < 100) {
                        $fail('شرح پروژه باید دست‌کم ۱۰۰ نویسهٔ غیرخالی داشته باشد.');
                    }
                    $lineCount = $this->estimatedDescriptionLines((string) $value);
                    if ($lineCount < 4) {
                        $fail('شرح پروژه باید دست‌کم چهار سطر متنی داشته باشد.');
                    } elseif ($lineCount > 32) {
                        $fail('شرح پروژه باید در محدوده حداکثر یک صفحه (حداکثر ۳۲ سطر متنی) باشد.');
                    }
                },
            ],

            'methodology' => [
                'required',
                'string',
                'max:10000',
            ],

            'start_date' => [
                'required',
                'date',
            ],

            'expected_end_date' => [
                'required',
                'date',
                'after_or_equal:start_date',
            ],

            'beneficiary_community' => [
                'nullable',
                'string',
                'max:255',
            ],

            'required_facilities' => [
                'nullable',
                'string',
                'max:5000',
            ],

            'additional_explanations' => [
                'nullable',
                'string',
                'max:5000',
            ],

            'keywords' => [
                'required',
                'array',
                'min:3',
                'max:8',
            ],

            'keywords.*' => [
                'required',
                'string',
                'max:100',
                'distinct:ignore_case',
            ],
        ], [
            'academic_semester.required' => 'انتخاب نیمسال تحصیلی الزامی است.',
            'academic_year.required' => 'سال تحصیلی الزامی است.',
            'short_description.required' => 'شرح خلاصه عنوان و اهداف پروژه الزامی است.',
            'objectives.required' => 'اهداف پروژه الزامی است.',
            'title.required' => 'عنوان پروژه الزامی است.',
            'project_description.required' => 'شرح کامل پروژه الزامی است.',
            'project_description.min' => 'شرح پروژه باید حداقل ۱۰۰ نویسه باشد.',
            'project_description.max' => 'شرح پروژه از محدوده حداکثر یک صفحه بیشتر است.',
            'methodology.required' => 'روش اجرای پروژه الزامی است.',
            'methodology.max' => 'روش اجرای پروژه نباید از ۱۰٬۰۰۰ نویسه بیشتر باشد.',
            'beneficiary_community.max' => 'جامعهٔ بهره‌مند نباید از ۲۵۵ نویسه بیشتر باشد.',
            'required_facilities.max' => 'امکانات موردنیاز نباید از ۵٬۰۰۰ نویسه بیشتر باشد.',
            'additional_explanations.max' => 'توضیحات تکمیلی نباید از ۵٬۰۰۰ نویسه بیشتر باشد.',
            'keywords.max' => 'حداکثر هشت کلیدواژه وارد کنید.',
            'start_date.required' => 'تاریخ شروع پروژه را مشخص کنید.',
            'expected_end_date.required' => 'تاریخ تقریبی پایان و تحویل پروژه را مشخص کنید.',
            'expected_end_date.after_or_equal' => 'تاریخ پایان نمی‌تواند قبل از تاریخ شروع باشد.',
            'keywords.required' => 'حداقل سه کلیدواژه وارد کنید.',
            'keywords.min' => 'حداقل سه کلیدواژه وارد کنید.',
            'keywords.*.distinct' => 'کلیدواژه‌ها نباید تکراری باشند.',
        ]);
    }

    /**
     * Estimate printed lines with an agreed, deterministic text width. The form
     * uses the same 85-character line estimate and 32-line one-page ceiling.
     */
    private function estimatedDescriptionLines(string $description): int
    {
        $paragraphs = preg_split('/\R/u', trim($description)) ?: [];
        $lines = 0;
        foreach ($paragraphs as $paragraph) {
            $length = mb_strlen(trim($paragraph));
            if ($length > 0) {
                $lines += (int) ceil($length / 85);
            }
        }

        return $lines;
    }

    /**
     * Student identity/contact fields are authoritative in the authenticated
     * account and its own profile, so never accept client-supplied copies.
     */
    private function ensureFormalStudentProfile(User $student): StudentProfile
    {
        $profile = $student->studentProfile;
        $requiredFields = [
            'student_id' => 'شماره دانشجویی',
            'semester_of_entry' => 'نیمسال ورود',
            'field_of_study' => 'رشته تحصیلی',
            'specialization' => 'گرایش',
            'degree_level' => 'مقطع تحصیلی',
            'education_system' => 'نظام آموزشی',
            'admission_year' => 'سال ورود به دانشکده',
            'postal_address' => 'نشانی پستی',
            'landline' => 'تلفن ثابت',
            'mobile' => 'تلفن همراه',
        ];
        $errors = [];
        foreach ($requiredFields as $field => $label) {
            if (!$profile || blank($profile->{$field})) {
                $errors[$field] = ["{$label} را در پروفایل تحصیلی تکمیل کنید."];
            }
        }

        if ($errors) {
            throw \Illuminate\Validation\ValidationException::withMessages($errors);
        }

        return $profile;
    }

    /**
     * بررسی گروه آموزشی دانشجو
     */
    private function getStudentAcademicGroup(User $student): AcademicGroup
    {
        $studentProfile = $student->studentProfile;
        if ($studentProfile?->academic_group_id && $student->academic_group_id
            && (int) $studentProfile->academic_group_id !== (int) $student->academic_group_id) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'academic_group' => ['گروه آموزشی پروفایل با گروه متصل به حساب دانشجو هم‌خوان نیست؛ پیش از ثبت، اطلاعات پروفایل را اصلاح کنید.'],
            ]);
        }
        $profileGroup = $studentProfile?->academicGroup;
        $accountGroup = $student->academicGroup;
        if ($studentProfile && filled($studentProfile->academic_group) && $profileGroup
            && trim($studentProfile->academic_group) !== $profileGroup->name) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'academic_group' => ['نام متنی گروه پروفایل با گروه canonical آن متفاوت است؛ پیش از ثبت، اطلاعات گروه را بررسی کنید.'],
            ]);
        }
        if ($studentProfile && filled($studentProfile->academic_group) && !$profileGroup && $accountGroup
            && trim($studentProfile->academic_group) !== $accountGroup->name) {
            throw \Illuminate\Validation\ValidationException::withMessages([
                'academic_group' => ['گروه متنی پروفایل با گروه متصل به حساب متفاوت است؛ پیش از ثبت، اطلاعات گروه را بررسی کنید.'],
            ]);
        }
        $academicGroup = $studentProfile?->academicGroup
            ?: $student->academicGroup;

        if (!$academicGroup) {
            throw ValidationException::withMessages([
                'academic_group' => [
                    'ابتدا یک گروه آموزشی معتبر را در پروفایل خود انتخاب کنید.',
                ],
            ]);
        }

        return $academicGroup;
    }

    /**
     * ذخیره کلیدواژه‌ها
     */
    private function saveKeywords(Proposal $proposal, array $keywords): void
    {
        $proposal->keywords()->delete();

        $proposal->keywords()->createMany(
            collect($keywords)
                ->map(fn ($keyword) => [
                    'keyword' => trim($keyword),
                ])
                ->all()
        );
    }

    /**
     * نمایش پروپوزال‌های دانشجوی واردشده
     */
    public function index(Request $request)
    {
        $this->ensureStudent($request);

        $proposals = Proposal::with([
            'keywords',
            'supervisor:id,name,email',
            'student:id,name,email,academic_group,academic_group_id',
            'student.studentProfile',
            'student.academicGroup:id,name',
            'academicGroup:id,name',
            'approvals.reviewer:id,name,role,roles',
        ])
            ->where('student_id', $request->user()->id)
            ->latest()
            ->get();

        return response()->json([
            'success' => true,
            'proposals' => $proposals,
        ]);
    }

    /**
     * نمایش جزئیات پروپوزال همراه با تاریخچه بررسی‌ها
     */
    public function show(Request $request, $id)
    {
        $this->ensureStudent($request);

        $proposal = Proposal::with([
            'keywords',
            'supervisor:id,name,email',
            'student:id,name,email,academic_group,academic_group_id',
            'student.studentProfile',
            'student.academicGroup:id,name',
            'academicGroup:id,name',
            'approvals.reviewer:id,name,role,roles',
        ])
            ->where('student_id', $request->user()->id)
            ->where('id', $id)
            ->firstOrFail();

        return response()->json([
            'success' => true,
            'proposal' => $proposal,
        ]);
    }

    /**
     * Public, code-protected tracking view. Only non-sensitive status metadata
     * is exposed; student contacts, reviewer comments and files stay private.
     */
    public function track(string $trackingCode)
    {
        $code = strtoupper(trim($trackingCode));
        if (!preg_match('/\ASP-[A-Z0-9]{12}\z/', $code)) {
            return $this->trackingNotFound();
        }

        $proposal = Proposal::query()->where('tracking_code', $code)->first();
        if (!$proposal) {
            return $this->trackingNotFound();
        }

        // Public output is an explicit allowlist. Never serialize the proposal,
        // student, reviewer, file, activity description, or admin-event model.
        $approvals = ProposalApproval::query()
            ->where('proposal_id', $proposal->id)
            ->orderByRaw('CASE WHEN reviewed_at IS NULL THEN 1 ELSE 0 END')
            ->orderBy('reviewed_at')
            ->orderBy('id')
            ->whereNotNull('reviewed_at')
            ->where('decision', '!=', 'pending')
            ->get(['id', 'stage', 'decision', 'reviewed_at']);
        $industryEvents = ProposalIndustryEvent::query()
            ->where('proposal_id', $proposal->id)
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get(['id', 'event_type', 'occurred_at', 'administrative_status']);
        $submissionLogs = ActivityLog::query()
            ->whereIn('target_type', ['proposal', Proposal::class])
            ->where('target_id', $proposal->id)
            ->whereIn('action', ['proposal.submitted', 'proposal.resubmitted'])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get(['id', 'action', 'created_at']);

        $history = collect();
        foreach ($submissionLogs as $log) {
            $history->push([
                'type' => $log->action === 'proposal.resubmitted' ? 'resubmission' : 'submission',
                'stage' => 'registration',
                'label' => $log->action === 'proposal.resubmitted' ? 'نسخهٔ اصلاح‌شده دوباره ارسال شد' : 'پروپوزال ثبت و ارسال شد',
                'occurred_at' => $log->created_at?->toISOString(),
                '_order' => (int) $log->id,
            ]);
        }
        if ($submissionLogs->isEmpty() && $proposal->status !== 'draft' && $proposal->submitted_at) {
            $history->push([
                'type' => 'submission',
                'stage' => 'registration',
                'label' => 'پروپوزال ثبت و ارسال شد',
                'occurred_at' => $proposal->submitted_at->toISOString(),
                '_order' => 0,
            ]);
        }

        $reviewLabels = [
            'supervisor' => 'استاد راهنما',
            'department_head' => 'مدیر گروه',
        ];
        $decisionLabels = [
            'approved' => 'تأیید شد',
            'revision_requested' => 'درخواست اصلاح شد',
            'rejected' => 'رد نهایی شد',
            'pending' => 'در انتظار بررسی',
        ];
        foreach ($approvals as $approval) {
            if (!isset($reviewLabels[$approval->stage], $decisionLabels[$approval->decision])) continue;
            $history->push([
                'type' => 'review',
                'stage' => $approval->stage,
                'label' => $reviewLabels[$approval->stage].' — '.$decisionLabels[$approval->decision],
                'occurred_at' => $approval->reviewed_at?->toISOString(),
                '_order' => 100000 + (int) $approval->id,
            ]);
        }

        $administrativeStatusLabels = [
            'referred' => 'در انتظار پیگیری مسئول ارتباط با صنعت',
            'in_progress' => 'پیگیری اداری در جریان است',
            'awaiting_response' => 'در انتظار پاسخ پیگیری اداری',
            'completed' => 'پیگیری اداری تکمیل شد',
            'closed' => 'پیگیری اداری بسته شد',
        ];
        foreach ($industryEvents as $event) {
            $label = match ($event->event_type) {
                'referral' => 'پروپوزال برای پیگیری اداری ارجاع شد',
                'status' => $administrativeStatusLabels[$event->administrative_status] ?? null,
                'follow_up' => 'اقدام پیگیری اداری ثبت شد',
                'final_result' => 'نتیجهٔ پیگیری اداری ثبت شد',
                default => null,
            };
            if (!$label) continue;
            $history->push([
                'type' => 'administrative',
                'stage' => 'industry_liaison',
                'label' => $label,
                'occurred_at' => $event->occurred_at?->toISOString(),
                '_order' => 200000 + (int) $event->id,
            ]);
        }

        $history = $history
            ->sort(function (array $left, array $right): int {
                $byDate = strcmp((string) ($left['occurred_at'] ?? ''), (string) ($right['occurred_at'] ?? ''));
                return $byDate !== 0 ? $byDate : ($left['_order'] <=> $right['_order']);
            })
            ->values()
            ->map(function (array $event): array {
                unset($event['_order']);
                return $event;
            });

        $statusLabel = $this->publicTrackingStatusLabel($proposal, $industryEvents);
        $workflow = $this->publicTrackingWorkflow($proposal, $approvals, $industryEvents);
        $current = collect($workflow)->firstWhere('state', 'current');
        $rejected = $proposal->status === 'rejected';
        $administrativeComplete = $proposal->status === 'approved'
            && $industryEvents->contains(fn (ProposalIndustryEvent $event) =>
                $event->event_type === 'final_result'
                || in_array($event->administrative_status, ['completed', 'closed'], true)
            );

        return response()->json([
            'success' => true,
            'tracking' => [
                'tracking_code' => $proposal->tracking_code,
                'status' => $this->publicTrackingStatusCode($proposal),
                'status_label' => $statusLabel,
                'current_stage' => $current['stage'] ?? ($rejected ? 'final_decision' : null),
                'current_stage_label' => $current['label'] ?? ($rejected ? 'رد نهایی — گردش‌کار متوقف شد' : $statusLabel),
                'is_final' => $rejected || $administrativeComplete,
                'workflow' => $workflow,
                'history' => $history,
            ],
        ]);
    }

    private function trackingNotFound()
    {
        return response()->json([
            'success' => false,
            'message' => 'پروپوزالی با این کد رهگیری یافت نشد.',
        ], 404);
    }

    private function publicTrackingStatusCode(Proposal $proposal): string
    {
        return match ($proposal->status) {
            'draft' => 'draft',
            'revision_requested' => 'revision_required',
            'approved' => 'approved',
            'rejected' => 'rejected',
            default => 'in_review',
        };
    }

    private function publicTrackingStatusLabel(Proposal $proposal, $industryEvents): string
    {
        return match ($proposal->status) {
            'draft' => 'پیش‌نویس ثبت‌شده',
            'submitted', 'supervisor_review' => 'در انتظار بررسی استاد راهنما',
            'revision_requested' => $proposal->revision_stage === 'department_head'
                ? 'درخواست اصلاح از مدیر گروه'
                : 'درخواست اصلاح از استاد راهنما',
            'supervisor_approved', 'department_review' => 'در انتظار بررسی مدیر گروه',
            'rejected' => 'رد نهایی — گردش‌کار متوقف شده است',
            'approved' => $this->publicAdministrativeStatusLabel($industryEvents),
            default => 'در حال بررسی',
        };
    }

    private function publicAdministrativeStatusLabel($industryEvents): string
    {
        $latest = $industryEvents
            ->filter(fn (ProposalIndustryEvent $event) =>
                $event->event_type === 'referral'
                || $event->event_type === 'status'
                || $event->event_type === 'final_result'
            )
            ->sortBy(fn (ProposalIndustryEvent $event) => [
                $event->occurred_at?->getTimestamp() ?? 0,
                (int) $event->id,
            ])
            ->last();

        if (!$latest) return 'تأیید نهایی مدیر گروه — در انتظار ارجاع اداری';
        if ($latest->event_type === 'final_result') return 'نتیجهٔ پیگیری اداری ثبت شده است';

        return match ($latest->administrative_status) {
            'referred' => 'در انتظار پیگیری مسئول ارتباط با صنعت',
            'in_progress' => 'پیگیری اداری در جریان است',
            'awaiting_response' => 'در انتظار پاسخ پیگیری اداری',
            'completed' => 'پیگیری اداری تکمیل شده است',
            'closed' => 'پیگیری اداری بسته شده است',
            default => 'در انتظار پیگیری مسئول ارتباط با صنعت',
        };
    }

    private function publicTrackingWorkflow(Proposal $proposal, $approvals, $industryEvents): array
    {
        $lastDecision = fn (string $stage) => $approvals->where('stage', $stage)->last()?->decision;
        $supervisorDecision = $lastDecision('supervisor');
        $departmentDecision = $lastDecision('department_head');
        $rejectedStage = $supervisorDecision === 'rejected'
            ? 'supervisor'
            : ($departmentDecision === 'rejected'
                ? 'department_head'
                : ($proposal->status === 'rejected'
                    ? ($departmentDecision !== null ? 'department_head' : 'supervisor')
                    : null));
        $workflow = [[
            'stage' => 'registration',
            'label' => 'ثبت پروپوزال',
            'state' => $proposal->status === 'draft' ? 'current' : 'done',
        ]];

        if ($proposal->status === 'draft') {
            $workflow[] = ['stage' => 'supervisor', 'label' => 'بررسی استاد راهنما', 'state' => 'upcoming'];
            $workflow[] = ['stage' => 'department_head', 'label' => 'بررسی مدیر گروه', 'state' => 'upcoming'];
            return $workflow;
        }

        $supervisorState = match (true) {
            $rejectedStage === 'supervisor' => 'rejected',
            $proposal->status === 'revision_requested' && $proposal->revision_stage === 'supervisor' => 'current',
            in_array($proposal->status, ['submitted', 'supervisor_review'], true) => 'current',
            in_array($proposal->status, ['supervisor_approved', 'department_review', 'approved'], true)
                || ($proposal->status === 'revision_requested' && $proposal->revision_stage === 'department_head')
                || $rejectedStage === 'department_head' => 'done',
            default => 'upcoming',
        };
        $workflow[] = [
            'stage' => 'supervisor',
            'label' => $supervisorState === 'current' && $proposal->status === 'revision_requested'
                ? 'اصلاح و ارسال مجدد نزد استاد راهنما'
                : ($supervisorState === 'rejected' ? 'رد نهایی توسط استاد راهنما' : 'بررسی استاد راهنما'),
            'state' => $supervisorState,
        ];
        if ($rejectedStage === 'supervisor') return $workflow;

        $departmentState = match (true) {
            $rejectedStage === 'department_head' => 'rejected',
            $proposal->status === 'revision_requested' && $proposal->revision_stage === 'department_head' => 'current',
            in_array($proposal->status, ['supervisor_approved', 'department_review'], true) => 'current',
            $proposal->status === 'approved' => 'done',
            default => 'upcoming',
        };
        $workflow[] = [
            'stage' => 'department_head',
            'label' => $departmentState === 'current' && $proposal->status === 'revision_requested'
                ? 'اصلاح و ارسال مجدد نزد مدیر گروه'
                : ($departmentState === 'rejected' ? 'رد نهایی توسط مدیر گروه' : 'بررسی مدیر گروه'),
            'state' => $departmentState,
        ];
        if ($rejectedStage === 'department_head') return $workflow;
        if ($proposal->status !== 'approved') return $workflow;

        $workflow[] = ['stage' => 'academic_decision', 'label' => 'تأیید نهایی مدیر گروه', 'state' => 'done'];
        $adminComplete = $industryEvents->contains(fn (ProposalIndustryEvent $event) =>
            $event->event_type === 'final_result'
            || in_array($event->administrative_status, ['completed', 'closed'], true)
        );
        $workflow[] = [
            'stage' => 'industry_liaison',
            'label' => 'پیگیری اداری توسط مسئول ارتباط با صنعت',
            'state' => $adminComplete ? 'done' : 'current',
        ];
        return $workflow;
    }

    /**
     * Delete an unsubmitted draft owned by the authenticated student.
     */
    public function destroy(Request $request, $id)
    {
        $this->ensureStudent($request);
        $student = $request->user();

        $filePaths = DB::transaction(function () use ($student, $id) {
            $proposal = Proposal::query()
                ->where('student_id', $student->id)
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            // Draft status alone is not sufficient: reject any record that
            // has already been assigned, submitted, or entered review history.
            if (
                $proposal->status !== 'draft'
                || $proposal->supervisor_id !== null
                || $proposal->submitted_at !== null
                || $proposal->approvals()->exists()
            ) {
                abort(409, 'فقط پیش‌نویسی که هنوز به استاد راهنما ارجاع نشده قابل حذف است.');
            }

            if ($proposal->relationshipInstances()->exists()) {
                abort(409, 'پیش‌نویسی که برای آن سابقهٔ رابطهٔ پیام‌رسانی ثبت شده قابل حذف نیست.');
            }

            $proposalId = (int) $proposal->id;
            $proposalTitle = $proposal->title;
            $filePaths = $proposal->files()->pluck('file_path')->all();
            $proposal->delete();

            ActivityLogger::record(
                $student,
                'proposal.deleted',
                "دانشجو پیش‌نویس پروپوزال «{$proposalTitle}» را حذف کرد.",
                'proposal',
                $proposalId,
                $proposalTitle,
                ['status' => 'draft'],
            );

            return $filePaths;
        });

        // File storage cannot participate in a database transaction. Delete
        // files only after the committed DB deletion to avoid losing files on
        // rollback; log any orphan cleanup that needs operational attention.
        $disk = Storage::disk(config('filesystems.default'));
        foreach ($filePaths as $filePath) {
            try {
                if ($disk->exists($filePath) && !$disk->delete($filePath)) {
                    Log::warning('Deleted draft proposal left a stored file behind.', [
                        'proposal_id' => (int) $id,
                    ]);
                }
            } catch (\Throwable $exception) {
                Log::warning('Could not remove a stored file after deleting its draft proposal.', [
                    'proposal_id' => (int) $id,
                    'exception' => $exception::class,
                ]);
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'پیش‌نویس پروپوزال حذف شد.',
        ]);
    }

    /**
     * ثبت پروپوزال جدید و ارجاع به استاد راهنما
     */
    public function store(Request $request)
    {
        $this->ensureStudent($request);

        $student = $request->user();
        $idempotencyKey = Validator::make([
            'idempotency_key' => $request->header('Idempotency-Key'),
        ], [
            'idempotency_key' => ['required', 'string', 'uuid'],
        ], [
            'idempotency_key.required' => 'شناسهٔ یکتای ارسال الزامی است.',
            'idempotency_key.uuid' => 'شناسهٔ یکتای ارسال معتبر نیست.',
        ])->validate()['idempotency_key'];

        $validated = $this->validateProposal($request);

        $supervisorId = $request->validate([
            'supervisor_id' => ['required', 'integer'],
        ], [
            'supervisor_id.required' => 'انتخاب استاد راهنما الزامی است.',
        ])['supervisor_id'];

        // Resolve a completed request before rechecking mutable profile/supervisor
        // state so a valid retry still receives its original result.
        $payloadHash = hash('sha256', json_encode([
            'proposal' => $validated,
            'supervisor_id' => (int) $supervisorId,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        $existingSubmission = $this->findIdempotentSubmission($idempotencyKey);
        if ($existingSubmission) {
            DB::transaction(fn () => app(RelationshipLifecycleService::class)->reconcileProposal($existingSubmission));

            return $this->idempotentSubmissionResponse($existingSubmission, $student, $payloadHash);
        }

        $request->validate([
            'supervisor_id' => ['exists:users,id'],
        ], [
            'supervisor_id.exists' => 'استاد راهنمای انتخاب‌شده معتبر نیست.',
        ]);

        $this->ensureFormalStudentProfile($student);
        $academicGroup = $this->getStudentAcademicGroup($student);

        // بررسی استاد راهنما با پشتیبانی از حساب‌های چندنقشی
        $supervisor = User::query()
            ->where('id', $supervisorId)
            ->where('is_active', true)
            ->where('academic_group_id', $academicGroup->id)
            ->first();

        if (!$supervisor || !$supervisor->hasRole('supervisor')) {
            throw ValidationException::withMessages([
                'supervisor_id' => [
                    'استاد راهنمای انتخاب‌شده فعال نیست یا به گروه آموزشی شما تعلق ندارد.',
                ],
            ]);
        }

        $sqliteLockRetries = 0;
        while (true) {
            try {
                $submission = DB::transaction(function () use (
                    $validated,
                    $student,
                    $supervisor,
                    $academicGroup,
                    $idempotencyKey,
                    $payloadHash
                ): array {
                    // Recheck inside the write transaction. The unique index
                    // remains the final guard when two transactions saw no row.
                    $existing = Proposal::query()
                        ->where('submission_idempotency_key', $idempotencyKey)
                        ->lockForUpdate()
                        ->first();
                    if ($existing) {
                        app(RelationshipLifecycleService::class)->reconcileProposal($existing);

                        return ['proposal' => $existing, 'replayed' => true];
                    }

                    $proposal = Proposal::create([
                        'student_id' => $student->id,
                        'supervisor_id' => $supervisor->id,
                        'academic_group_id' => $academicGroup->id,
                        'submission_idempotency_key' => $idempotencyKey,
                        'submission_payload_hash' => $payloadHash,

                        'title' => $validated['title'],
                        'academic_semester' => $validated['academic_semester'],
                        'academic_year' => $validated['academic_year'],
                        'short_description' => $validated['short_description'] ?? null,
                        'objectives' => $validated['objectives'] ?? null,
                        'project_description' => $validated['project_description'],
                        'methodology' => $validated['methodology'],

                        'start_date' => $validated['start_date'] ?? null,
                        'expected_end_date' => $validated['expected_end_date'] ?? null,

                        'beneficiary_community' => $validated['beneficiary_community'] ?? null,
                        'required_facilities' => $validated['required_facilities'] ?? null,
                        'additional_explanations' => $validated['additional_explanations'] ?? null,

                        'status' => 'supervisor_review',
                        'submitted_at' => now(),
                    ]);

                    $this->saveKeywords($proposal, $validated['keywords']);
                    app(RelationshipLifecycleService::class)->reconcileProposal($proposal);
                    InternalNotificationWriter::send(
                        $student,
                        'proposal_registered',
                        'ثبت موفق پروپوزال',
                        "پروپوزال «{$proposal->title}» با موفقیت ثبت و برای استاد راهنما ارسال شد.",
                        $proposal,
                        "proposal:{$proposal->id}:registered",
                    );
                    InternalNotificationWriter::send(
                        $supervisor,
                        'proposal_referred_supervisor',
                        'ارجاع پروپوزال برای بررسی',
                        "پروپوزال «{$proposal->title}» از سوی دانشجو {$student->name} برای بررسی شما ارجاع شد.",
                        $proposal,
                        "proposal:{$proposal->id}:supervisor:submitted",
                    );
                    ActivityLogger::record(
                        $student,
                        'proposal.submitted',
                        "پروپوزال «{$proposal->title}» برای بررسی ارسال شد.",
                        'proposal',
                        $proposal->id,
                        $proposal->title,
                        ['status' => $proposal->status],
                    );

                    return [
                        'proposal' => $proposal->load([
                            'keywords',
                            'supervisor:id,name,email',
                            'student:id,name,email,academic_group,academic_group_id',
                            'student.studentProfile',
                            'student.academicGroup:id,name',
                            'academicGroup:id,name',
                        ]),
                        'replayed' => false,
                    ];
                }, DB::connection()->getDriverName() === 'sqlite' ? 1 : 3);

                break;
            } catch (QueryException $exception) {
                // Unique-key collisions are resolved from the committed winner.
                // SQLite may instead report SQLITE_BUSY/LOCKED while that writer
                // is committing; retry briefly rather than returning a false 5xx.
                $racedSubmission = $this->findIdempotentSubmission($idempotencyKey);
                if ($racedSubmission) {
                    return $this->idempotentSubmissionResponse($racedSubmission, $student, $payloadHash);
                }

                if ($this->isSqliteLockError($exception) && $sqliteLockRetries < 5) {
                    usleep(50000 * (2 ** $sqliteLockRetries));
                    $sqliteLockRetries++;
                    continue;
                }

                throw $exception;
            }
        }

        $proposal = $submission['proposal'];
        if ($submission['replayed']) {
            return $this->idempotentSubmissionResponse($proposal, $student, $payloadHash);
        }

        return response()->json([
            'success' => true,
            'message' => 'پروپوزال با موفقیت ثبت و برای استاد راهنما ارسال شد.',
            'proposal' => $proposal,
        ], 201);
    }

    private function findIdempotentSubmission(string $idempotencyKey): ?Proposal
    {
        $retries = 0;
        while (true) {
            try {
                return Proposal::query()
                    ->where('submission_idempotency_key', $idempotencyKey)
                    ->first();
            } catch (QueryException $exception) {
                if (!$this->isSqliteLockError($exception) || $retries >= 5) {
                    throw $exception;
                }

                usleep(50000 * (2 ** $retries));
                $retries++;
            }
        }
    }

    private function isSqliteLockError(QueryException $exception): bool
    {
        return DB::connection()->getDriverName() === 'sqlite'
            && preg_match('/(?:database|table).*locked|SQLITE_(?:BUSY|LOCKED)/i', $exception->getMessage()) === 1;
    }

    /** Return the original result for a retry, without exposing another student's record. */
    private function idempotentSubmissionResponse(Proposal $proposal, User $student, string $payloadHash)
    {
        if ((int) $proposal->student_id !== (int) $student->id
            || !hash_equals((string) $proposal->submission_payload_hash, $payloadHash)) {
            abort(409, 'این شناسهٔ ارسال پیش‌تر برای درخواست دیگری استفاده شده است.');
        }

        $proposal->load([
            'keywords',
            'supervisor:id,name,email',
            'student:id,name,email,academic_group,academic_group_id',
            'student.studentProfile',
            'student.academicGroup:id,name',
            'academicGroup:id,name',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'این پروپوزال پیش‌تر با موفقیت ثبت شده است.',
            'proposal' => $proposal,
        ], 200);
    }

    /**
     * ویرایش پروپوزالی که برای اصلاح به دانشجو برگشته است
     */
    public function update(Request $request, $id)
    {
        $this->ensureStudent($request);
        $student = $request->user();

        // Scope ownership before any mutation. A final rejection is immutable,
        // even if the caller submits a status field intended to reopen it.
        $proposal = Proposal::query()
            ->where('student_id', $student->id)
            ->whereKey($id)
            ->firstOrFail();

        if ($proposal->status === 'rejected') {
            abort(409, 'این پروپوزال به‌صورت نهایی رد شده است؛ برای درخواست دوباره یک پروپوزال جدید ثبت کنید.');
        }

        if ($proposal->status !== 'revision_requested') {
            throw ValidationException::withMessages([
                'proposal' => [
                    'فقط پروپوزال‌هایی که برای اصلاح بازگردانده شده‌اند قابل ویرایش هستند.',
                ],
            ]);
        }

        $validated = $this->validateProposal($request);

        $proposal = DB::transaction(function () use ($student, $id, $validated) {
            // Re-read and lock inside the mutation transaction so a concurrent
            // final review cannot race a student resubmission.
            $proposal = Proposal::query()
                ->where('student_id', $student->id)
                ->whereKey($id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($proposal->status === 'rejected') {
                abort(409, 'این پروپوزال به‌صورت نهایی رد شده است؛ برای درخواست دوباره یک پروپوزال جدید ثبت کنید.');
            }

            if ($proposal->status !== 'revision_requested') {
                throw ValidationException::withMessages([
                    'proposal' => ['این پروپوزال دیگر در وضعیت نیازمند اصلاح نیست.'],
                ]);
            }

            $revisionStage = $proposal->revision_stage;
            if (!in_array($revisionStage, ['supervisor', 'department_head'], true)) {
                throw ValidationException::withMessages([
                    'revision_stage' => ['مرحله درخواست اصلاح پروپوزال معتبر نیست.'],
                ]);
            }

            $proposal->update([
                'title' => $validated['title'],
                'academic_semester' => $validated['academic_semester'],
                'academic_year' => $validated['academic_year'],
                'short_description' => $validated['short_description'] ?? null,
                'objectives' => $validated['objectives'] ?? null,
                'project_description' => $validated['project_description'],
                'methodology' => $validated['methodology'],
                'start_date' => $validated['start_date'] ?? null,
                'expected_end_date' => $validated['expected_end_date'] ?? null,
                'beneficiary_community' => $validated['beneficiary_community'] ?? null,
                'required_facilities' => $validated['required_facilities'] ?? null,
                'additional_explanations' => $validated['additional_explanations'] ?? null,
                // Re-enter at the stage that requested the changes.
                'status' => $revisionStage === 'supervisor'
                    ? 'supervisor_review'
                    : 'department_review',
                'revision_stage' => null,
                'submitted_at' => now(),
            ]);
            app(RelationshipLifecycleService::class)->reconcileProposal($proposal);

            // Review decisions and comments are append-only; retain all prior rows.
            $this->saveKeywords($proposal, $validated['keywords']);
            $submissionKey = (string) $proposal->approvals()->count();
            InternalNotificationWriter::send(
                $student,
                'proposal_resubmitted',
                'ثبت اصلاحات پروپوزال',
                "اصلاحات پروپوزال «{$proposal->title}» با موفقیت ثبت و برای ادامه بررسی ارسال شد.",
                $proposal,
                "proposal:{$proposal->id}:resubmitted:{$submissionKey}",
            );
            if ($proposal->supervisor) {
                InternalNotificationWriter::send(
                    $proposal->supervisor,
                    'proposal_referred_supervisor',
                    'ارجاع نسخه اصلاح‌شده برای بررسی',
                    "نسخه اصلاح‌شده پروپوزال «{$proposal->title}» برای بررسی دوباره ارسال شد.",
                    $proposal,
                    "proposal:{$proposal->id}:supervisor:resubmitted:{$submissionKey}",
                );
            }

            return $proposal->refresh();
        });

        $proposal->load(['keywords', 'supervisor:id,name,email', 'student:id,name,email,academic_group,academic_group_id', 'student.studentProfile', 'student.academicGroup:id,name', 'academicGroup:id,name']);
        ActivityLogger::record(
            $student,
            'proposal.resubmitted',
            "پروپوزال «{$proposal->title}» پس از اصلاح دوباره ارسال شد.",
            'proposal',
            $proposal->id,
            $proposal->title,
            ['status' => $proposal->status],
        );

        return response()->json([
            'success' => true,
            'message' => $proposal->status === 'supervisor_review'
                ? 'پروپوزال اصلاح و مجدداً برای استاد راهنما ارسال شد.'
                : 'پروپوزال اصلاح و مجدداً برای مدیر گروه ارسال شد.',
            'proposal' => $proposal,
        ]);
    }

}

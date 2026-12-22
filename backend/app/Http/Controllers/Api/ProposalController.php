<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\Proposal;
use App\Models\User;
use App\Models\StudentProfile;
use App\Support\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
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
            ],

            'required_facilities' => [
                'nullable',
                'string',
            ],

            'additional_explanations' => [
                'nullable',
                'string',
            ],

            'keywords' => [
                'required',
                'array',
                'min:3',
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
        $proposal = Proposal::query()
            ->where('tracking_code', strtoupper(trim($trackingCode)))
            ->firstOrFail();

        $labels = [
            'draft' => 'پیش‌نویس',
            'submitted' => 'ثبت شده',
            'supervisor_review' => 'در انتظار بررسی استاد راهنما',
            'revision_requested' => 'نیازمند اصلاح',
            'supervisor_approved' => 'تأیید استاد راهنما',
            'department_review' => 'در انتظار بررسی مدیر گروه',
            'approved' => 'تأیید نهایی',
            'rejected' => 'رد نهایی',
        ];

        return response()->json([
            'success' => true,
            'tracking' => [
                'tracking_code' => $proposal->tracking_code,
                'title' => $proposal->title,
                'status' => $proposal->status,
                'status_label' => $labels[$proposal->status] ?? 'در حال بررسی',
                'submitted_at' => $proposal->submitted_at,
                'updated_at' => $proposal->updated_at,
                'academic_semester' => $proposal->academic_semester,
                'revision_stage' => $proposal->revision_stage,
                'academic_year' => $proposal->academic_year,
            ],
        ]);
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
                        'file_path' => $filePath,
                    ]);
                }
            } catch (\Throwable $exception) {
                Log::warning('Could not remove a stored file after deleting its draft proposal.', [
                    'proposal_id' => (int) $id,
                    'file_path' => $filePath,
                    'exception' => $exception->getMessage(),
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

        $validated = $this->validateProposal($request);

        $supervisorId = $request->validate([
            'supervisor_id' => [
                'required',
                'integer',
                'exists:users,id',
            ],
        ], [
            'supervisor_id.required' => 'انتخاب استاد راهنما الزامی است.',
            'supervisor_id.exists' => 'استاد راهنمای انتخاب‌شده معتبر نیست.',
        ])['supervisor_id'];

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

        $proposal = DB::transaction(function () use (
            $validated,
            $student,
            $supervisor,
            $academicGroup
        ) {
            $proposal = Proposal::create([
                'student_id' => $student->id,
                'supervisor_id' => $supervisor->id,
                'academic_group_id' => $academicGroup->id,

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

            return $proposal->load([
                'keywords',
                'supervisor:id,name,email',
                'student:id,name,email,academic_group,academic_group_id',
                'student.studentProfile',
                'student.academicGroup:id,name',
                'academicGroup:id,name',
            ]);
        });

        ActivityLogger::record(
            $student,
            'proposal.submitted',
            "پروپوزال «{$proposal->title}» برای بررسی ارسال شد.",
            'proposal',
            $proposal->id,
            $proposal->title,
            ['status' => $proposal->status],
        );

        return response()->json([
            'success' => true,
            'message' => 'پروپوزال با موفقیت ثبت و برای استاد راهنما ارسال شد.',
            'proposal' => $proposal,
        ], 201);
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

            // Review decisions and comments are append-only; retain all prior rows.
            $this->saveKeywords($proposal, $validated['keywords']);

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

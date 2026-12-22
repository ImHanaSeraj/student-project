<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\Proposal;
use App\Models\User;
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
            'title' => [
                'required',
                'string',
                'max:255',
            ],

            'short_description' => [
                'nullable',
                'string',
            ],

            'objectives' => [
                'nullable',
                'string',
            ],

            'project_description' => [
                'required',
                'string',
                'min:100',
            ],

            'methodology' => [
                'required',
                'string',
            ],

            'start_date' => [
                'nullable',
                'date',
            ],

            'expected_end_date' => [
                'nullable',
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
            'title.required' => 'عنوان پروژه الزامی است.',
            'project_description.required' => 'شرح کامل پروژه الزامی است.',
            'project_description.min' => 'شرح پروژه باید حداقل ۱۰۰ نویسه باشد.',
            'methodology.required' => 'روش اجرای پروژه الزامی است.',
            'expected_end_date.after_or_equal' => 'تاریخ پایان نمی‌تواند قبل از تاریخ شروع باشد.',
            'keywords.required' => 'حداقل سه کلیدواژه وارد کنید.',
            'keywords.min' => 'حداقل سه کلیدواژه وارد کنید.',
            'keywords.*.distinct' => 'کلیدواژه‌ها نباید تکراری باشند.',
        ]);
    }

    /**
     * بررسی گروه آموزشی دانشجو
     */
    private function getStudentAcademicGroup(User $student): AcademicGroup
    {
        $studentProfile = $student->studentProfile;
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
            'supervisor:id,name',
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
            'supervisor:id,name',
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
            $supervisor
        ) {
            $proposal = Proposal::create([
                'student_id' => $student->id,
                'supervisor_id' => $supervisor->id,

                'title' => $validated['title'],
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
                'supervisor:id,name',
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

        $proposal->load(['keywords', 'supervisor:id,name']);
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

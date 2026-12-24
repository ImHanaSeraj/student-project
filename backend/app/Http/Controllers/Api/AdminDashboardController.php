<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\ActivityLog;
use App\Models\Proposal;
use App\Models\User;
use App\Services\Messaging\RelationshipLifecycleService;
use App\Support\ActivityLogger;
use App\Support\InternalNotificationWriter;
use App\Services\AdminReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminDashboardController extends Controller
{
    private const ROLES = User::ROLES;
    private const CANONICAL_ACADEMIC_GROUP_ID = 1;
    private const CANONICAL_ACADEMIC_GROUP_NAME = 'مهندسی حرفه ای نرم افزار';
    private const PROPOSAL_RESET_CONFIRMATION = 'RESET NON-REJECTED PROPOSALS';

    private function assertSystemAdmin(Request $request): void
    {
        if (!$request->user() || !$request->user()->hasRole('admin')) {
            abort(403, 'فقط مدیر سامانه اجازه انجام این عملیات را دارد.');
        }
    }

    private function notifyOtherAdmins(User $actor, string $title, string $message, int $activityId): void
    {
        foreach (InternalNotificationWriter::activeAdminsExcept((int) $actor->id) as $recipient) {
            InternalNotificationWriter::send(
                $recipient,
                'admin_activity',
                $title,
                $message,
                null,
                'admin-activity-'.$activityId,
            );
        }
    }

    private function isProtectedAdmin(User $user): bool
    {
        $protectedEmail = strtolower(trim((string) config('admin.email')));
        return $protectedEmail !== '' && strtolower(trim($user->email)) === $protectedEmail;
    }

    private function assertCompatibleRoles(array $roles): void
    {
        if (
            in_array('industry_liaison', $roles, true)
            && array_intersect($roles, ['supervisor', 'department_head']) !== []
        ) {
            throw ValidationException::withMessages([
                'roles' => ['نقش مسئول ارتباط با صنعت نباید با نقش تصمیم‌گیری علمی استاد یا مدیر گروه ترکیب شود.'],
            ]);
        }
    }

    private function rolesRequireAcademicGroup(array $roles): bool
    {
        return array_intersect($roles, ['student', 'supervisor', 'department_head']) !== [];
    }

    private function validateManagedGroupIds(array $groupIds, ?User $user = null): array
    {
        $groupIds = array_values(array_unique(array_map('intval', $groupIds)));
        $existingIds = $user
            ? $user->managedAcademicGroups()->pluck('academic_groups.id')->map(fn ($id) => (int) $id)->all()
            : [];
        $eligibleIds = AcademicGroup::query()
            ->whereIn('id', $groupIds)
            ->where(function ($query) use ($existingIds) {
                $query->where('is_active', true);
                if ($existingIds !== []) {
                    $query->orWhereIn('id', $existingIds);
                }
            })
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if (count($eligibleIds) !== count($groupIds)) {
            throw ValidationException::withMessages([
                'managed_group_ids' => ['فقط گروه‌های فعال یا گروه‌های قبلاً متصل به این مسئول قابل تخصیص هستند.'],
            ]);
        }

        return $groupIds;
    }

    private function assertUniqueNormalizedEmail(string $email, ?int $exceptUserId = null): void
    {
        $query = User::query()->whereRaw('LOWER(email) = ?', [strtolower(trim($email))]);
        if ($exceptUserId !== null) {
            $query->where('id', '<>', $exceptUserId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages(['email' => ['این نشانی ایمیل قبلاً برای حساب دیگری ثبت شده است.']]);
        }
    }

    private function assertUniqueNormalizedGroup(string $name, ?int $exceptGroupId = null): void
    {
        $query = AcademicGroup::query()->whereRaw('LOWER(name) = ?', [strtolower(trim($name))]);
        if ($exceptGroupId !== null) {
            $query->where('id', '<>', $exceptGroupId);
        }

        if ($query->exists()) {
            throw ValidationException::withMessages(['name' => ['این نام گروه آموزشی قبلاً ثبت شده است.']]);
        }
    }

    public function overview()
    {
        $roleCounts = array_fill_keys(self::ROLES, 0);
        foreach (User::query()->where('is_anonymized', false)->select(['role', 'roles'])->cursor() as $user) {
            foreach (self::ROLES as $role) {
                if ($user->hasRole($role)) {
                    $roleCounts[$role]++;
                }
            }
        }

        $proposalStatuses = Proposal::query()
            ->select('status', DB::raw('COUNT(*) as total'))
            ->groupBy('status')
            ->pluck('total', 'status')
            ->map(fn ($total) => (int) $total);

        $firstDay = now()->subDays(6)->startOfDay();
        $proposalTrend = Proposal::query()
            ->where('created_at', '>=', $firstDay)
            ->selectRaw('DATE(created_at) as activity_date, COUNT(*) as total')
            ->groupBy('activity_date')
            ->pluck('total', 'activity_date');
        $userTrend = User::query()
            ->where('is_anonymized', false)
            ->where('created_at', '>=', $firstDay)
            ->selectRaw('DATE(created_at) as activity_date, COUNT(*) as total')
            ->groupBy('activity_date')
            ->pluck('total', 'activity_date');

        $trend = collect(range(6, 0))->map(function (int $daysAgo) use ($proposalTrend, $userTrend) {
            $date = now()->subDays($daysAgo)->toDateString();
            return [
                'date' => $date,
                'proposals' => (int) ($proposalTrend[$date] ?? 0),
                'users' => (int) ($userTrend[$date] ?? 0),
            ];
        })->values();

        $recentActivity = ActivityLog::query()
            ->with('actor:id,name')
            ->latest('created_at')
            ->limit(8)
            ->get()
            ->map(fn (ActivityLog $log) => $this->serializeActivity($log));

        return response()->json([
            'success' => true,
            'stats' => [
                'users' => User::where('is_anonymized', false)->count(),
                'active_users' => User::where('is_anonymized', false)->where('is_active', true)->count(),
                'inactive_users' => User::where('is_anonymized', false)->where('is_active', false)->count(),
                'proposals' => Proposal::count(),
                'pending_proposals' => Proposal::whereIn('status', [
                    'submitted', 'supervisor_review', 'supervisor_approved',
                    'department_review', 'revision_requested',
                ])->count(),
                'approved_proposals' => Proposal::where('status', 'approved')->count(),
                'rejected_proposals' => Proposal::where('status', 'rejected')->count(),
                'groups' => AcademicGroup::count(),
                'active_groups' => AcademicGroup::where('is_active', true)->count(),
            ],
            'role_counts' => $roleCounts,
            'proposal_statuses' => $proposalStatuses,
            'trend' => $trend,
            'recent_activity' => $recentActivity,
        ]);
    }

    /**
     * Permanently remove non-rejected proposal records and their dependent data.
     * Final rejected cases and their complete evidence/history are immutable.
     */
    public function resetProposals(Request $request)
    {
        $request->validate([
            'confirmation' => ['required', 'string', Rule::in([self::PROPOSAL_RESET_CONFIRMATION])],
        ], [
            'confirmation.in' => 'عبارت تأیید حذف پروپوزال‌ها معتبر نیست.',
        ]);

        $summary = DB::transaction(function () use ($request) {
            // Rejected is an immutable final decision; a general reset must
            // never erase its proposal, evidence, or review/audit history.
            $lockedProposals = Proposal::query()
                ->lockForUpdate()
                ->get(['id', 'status']);
            $proposalsWithPermanentLiaisonHistory = DB::table('proposal_industry_events')
                ->distinct()
                ->pluck('proposal_id');
            $proposalsWithMessagingHistory = DB::table('relationship_instances')
                ->distinct()
                ->pluck('proposal_id');
            $proposalIds = $lockedProposals
                ->reject(fn (Proposal $proposal) =>
                    $proposal->status === 'rejected'
                    || $proposalsWithPermanentLiaisonHistory->contains($proposal->id)
                    || $proposalsWithMessagingHistory->contains($proposal->id)
                )
                ->pluck('id')
                ->values();
            $filePaths = DB::table('proposal_files')
                ->whereIn('proposal_id', $proposalIds)
                ->pluck('file_path')
                ->all();

            $counts = [
                'proposals' => $proposalIds->count(),
                'preserved_final_rejections' => $lockedProposals->where('status', 'rejected')->count(),
                'preserved_liaison_history' => $lockedProposals->filter(fn (Proposal $proposal) =>
                    $proposal->status !== 'rejected'
                    && $proposalsWithPermanentLiaisonHistory->contains($proposal->id)
                )->count(),
                'preserved_messaging_history' => $lockedProposals->filter(fn (Proposal $proposal) =>
                    $proposalsWithMessagingHistory->contains($proposal->id)
                )->count(),
                'approvals' => DB::table('proposal_approvals')->whereIn('proposal_id', $proposalIds)->count(),
                'keywords' => DB::table('proposal_keywords')->whereIn('proposal_id', $proposalIds)->count(),
                'files' => count($filePaths),
                'proposal_activity_logs' => ActivityLog::query()
                    ->where('target_type', 'proposal')
                    ->whereIn('target_id', $proposalIds)
                    ->count(),
            ];

            ActivityLog::query()
                ->where('target_type', 'proposal')
                ->whereIn('target_id', $proposalIds)
                ->delete();
            Proposal::query()->whereIn('id', $proposalIds)->delete();

            $activity = ActivityLogger::record(
                $request->user(),
                'admin.proposals.reset',
                'مدیر سامانه پروپوزال‌های غیرردنهاییِ فاقد تاریخچه اداری را بازنشانی کرد؛ ردهای نهایی و پرونده‌های دارای سابقه دائمی ارتباط با صنعت حفظ شدند.',
                'proposal_reset',
                null,
                null,
                $counts,
            );
            if ($counts['proposals'] > 0) {
                $this->notifyOtherAdmins($request->user(), 'بازنشانی پروپوزال‌ها', 'مدیر سامانه پروپوزال‌های واجد شرایط را بازنشانی کرد.', (int) $activity->id);
            }

            return $counts + ['file_paths' => $filePaths];
        });

        $disk = Storage::disk(config('filesystems.default'));
        $fileCleanupPending = 0;
        foreach ($summary['file_paths'] as $filePath) {
            try {
                if ($disk->exists($filePath) && !$disk->delete($filePath)) {
                    $fileCleanupPending++;
                }
            } catch (\Throwable $exception) {
                $fileCleanupPending++;
                Log::warning('Could not remove a stored file after the admin proposal reset.', [
                    'exception' => $exception::class,
                ]);
            }
        }

        unset($summary['file_paths']);

        return response()->json([
            'success' => true,
            'message' => 'پروپوزال‌های غیرردنهاییِ فاقد سابقه پیگیری اداری و داده‌های وابسته حذف شدند؛ پرونده‌های ردنهایی و تمام پروپوزال‌های دارای تاریخچه دائمی ارتباط با صنعت حفظ شدند. حساب‌ها، نقش‌ها، پروفایل‌ها، گروه‌ها و گزارش‌های حسابرسی نامرتبط نیز حفظ شدند.',
            'deleted' => $summary,
            'file_cleanup_pending' => $fileCleanupPending,
        ]);
    }

    public function proposals(Request $request)
    {
        $statuses = ['draft', 'submitted', 'supervisor_review', 'revision_requested', 'supervisor_approved', 'department_review', 'approved', 'rejected'];
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'status' => ['nullable', Rule::in($statuses)],
            'group_id' => ['nullable', 'integer', 'exists:academic_groups,id'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:50'],
            'sort_by' => ['nullable', Rule::in(['title', 'tracking_code', 'student', 'supervisor', 'academic_group', 'status', 'created_at', 'submitted_at', 'approved_at'])],
            'sort_direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $query = Proposal::query()->with([
            'student:id,name,email,academic_group,academic_group_id',
            'student.academicGroup:id,name',
            'supervisor:id,name,email',
            'academicGroup:id,name',
        ]);
        if (!empty($filters['q'])) {
            $search = trim($filters['q']);
            $query->where(function ($builder) use ($search) {
                $builder->where('title', 'like', "%{$search}%")
                    ->orWhere('tracking_code', 'like', "%{$search}%")
                    ->orWhereHas('student', fn ($student) => $student->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
                    ->orWhereHas('supervisor', fn ($supervisor) => $supervisor->where('name', 'like', "%{$search}%"));
            });
        }
        if (!empty($filters['status'])) $query->where('status', $filters['status']);
        if (!empty($filters['group_id'])) $query->where('academic_group_id', $filters['group_id']);
        if (!empty($filters['from'])) $query->whereDate('created_at', '>=', $filters['from']);
        if (!empty($filters['to'])) $query->whereDate('created_at', '<=', $filters['to']);

        $proposalSortColumns = [
            'title' => 'proposals.title',
            'tracking_code' => 'proposals.tracking_code',
            'status' => 'proposals.status',
            'created_at' => 'proposals.created_at',
            'submitted_at' => 'proposals.submitted_at',
            'approved_at' => 'proposals.approved_at',
        ];
        $sortBy = $filters['sort_by'] ?? 'created_at';
        $sortDirection = $filters['sort_direction'] ?? 'desc';
        if (isset($proposalSortColumns[$sortBy])) {
            $query->orderBy($proposalSortColumns[$sortBy], $sortDirection);
        } elseif ($sortBy === 'student') {
            $query->orderBy(User::query()->select('name')->whereColumn('users.id', 'proposals.student_id'), $sortDirection);
        } elseif ($sortBy === 'supervisor') {
            $query->orderBy(User::query()->select('name')->whereColumn('users.id', 'proposals.supervisor_id'), $sortDirection);
        } elseif ($sortBy === 'academic_group') {
            $query->orderBy(AcademicGroup::query()->select('name')->whereColumn('academic_groups.id', 'proposals.academic_group_id'), $sortDirection);
        }
        $proposals = $query->orderBy('proposals.id', 'desc')->paginate((int) ($filters['per_page'] ?? 15))->withQueryString();
        $proposals->through(fn (Proposal $proposal) => $this->serializeAdminProposal($proposal));

        return response()->json([
            'success' => true,
            'proposals' => $proposals->items(),
            'pagination' => [
                'current_page' => $proposals->currentPage(),
                'last_page' => $proposals->lastPage(),
                'per_page' => $proposals->perPage(),
                'total' => $proposals->total(),
            ],
        ]);
    }

    public function proposalDetails(Request $request, Proposal $proposal)
    {
        $proposal->load([
            'student:id,name,email,academic_group,academic_group_id',
            'student.academicGroup:id,name',
            'supervisor:id,name,email',
            'academicGroup:id,name',
            'keywords:id,proposal_id,keyword',
            'approvals.reviewer:id,name,email,role,roles',
            'files:id,proposal_id,uploaded_by,original_name,mime_type,file_size,file_type,created_at',
            'industryEvents',
        ]);
        $activity = ActivityLog::query()
            ->with('actor:id,name')
            ->where(function ($query) use ($proposal) {
                $query->where('target_type', 'proposal')->orWhere('target_type', Proposal::class);
            })
            ->where('target_id', $proposal->id)
            ->latest('created_at')
            ->get()
            ->map(fn (ActivityLog $log) => $this->serializeActivity($log));

        return response()->json([
            'success' => true,
            'proposal' => $this->serializeAdminProposal($proposal, true),
            'activity' => $activity,
        ]);
    }

    public function downloadProposalFile(Request $request, Proposal $proposal, int $fileId)
    {
        $file = $proposal->files()->whereKey($fileId)->firstOrFail();
        $disk = Storage::disk(config('filesystems.default'));
        abort_unless($disk->exists($file->file_path), 404, 'فایل در فضای ذخیره‌سازی موجود نیست.');
        $name = basename(str_replace(chr(92), '/', (string) $file->original_name));
        $name = preg_replace('/[\x00-\x1F\x7F"\\\\]/u', '_', $name) ?: 'proposal-file';

        return $disk->download($file->file_path, $name, [
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    private function validatedReportFilters(Request $request): array
    {
        return $request->validate([
            'status' => ['nullable', Rule::in(AdminReportService::STATUSES)],
            'group_id' => ['nullable', 'integer', 'exists:academic_groups,id'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'user_id' => ['nullable', 'integer', 'exists:users,id'],
            'q' => ['nullable', 'string', 'max:150'],
        ]);
    }

    public function reportOverview(Request $request)
    {
        $filters = $this->validatedReportFilters($request);

        return response()->json(app(AdminReportService::class)->overview($filters));
    }

    public function exportReport(Request $request)
    {
        $filters = $this->validatedReportFilters($request);

        return response()->streamDownload(function () use ($filters): void {
            $output = fopen('php://output', 'w');
            try {
                app(AdminReportService::class)->writeCsv($filters, $output);
            } finally {
                if (is_resource($output)) fclose($output);
            }
        }, 'student-project-reports.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function settings()
    {
        $stored = DB::table('system_settings')->pluck('value', 'setting_key');
        return response()->json([
            'success' => true,
            'settings' => [
                'site_name' => $stored['site_name'] ?? config('app.name'),
                'support_email' => $stored['support_email'] ?? '',
                'support_phone' => $stored['support_phone'] ?? '',
                'public_notice' => $stored['public_notice'] ?? '',
            ],
        ]);
    }

    public function updateSettings(Request $request)
    {
        $validated = $request->validate([
            'site_name' => ['required', 'string', 'min:2', 'max:120'],
            'support_email' => ['nullable', 'email', 'max:255'],
            'support_phone' => ['nullable', 'string', 'max:40'],
            'public_notice' => ['nullable', 'string', 'max:500'],
        ]);
        $keys = ['site_name', 'support_email', 'support_phone', 'public_notice'];
        $before = DB::table('system_settings')->whereIn('setting_key', $keys)->pluck('value', 'setting_key')->all();
        $after = array_map(fn ($key) => trim((string) ($validated[$key] ?? '')), array_combine($keys, $keys));
        $after['support_email'] = strtolower($after['support_email']);
        DB::transaction(function () use ($request, $keys, $before, $after): void {
            foreach ($keys as $key) {
                $values = ['value' => $after[$key], 'updated_by' => $request->user()->id, 'updated_at' => now()];
                $exists = DB::table('system_settings')->where('setting_key', $key)->exists();
                if ($exists) {
                    DB::table('system_settings')->where('setting_key', $key)->update($values);
                } else {
                    DB::table('system_settings')->insert($values + ['setting_key' => $key, 'created_at' => now()]);
                }
            }
            if ($before !== $after) {
                $activity = ActivityLogger::record(
                    $request->user(),
                    'settings.updated',
                    'تنظیمات عمومی سامانه به‌روزرسانی شد.',
                    'system_settings',
                    null,
                    'تنظیمات عمومی',
                    ['before' => $before, 'after' => $after],
                );
                $this->notifyOtherAdmins($request->user(), 'تنظیمات سامانه تغییر کرد', 'تنظیمات عمومی سامانه توسط مدیر دیگری به‌روزرسانی شد.', (int) $activity->id);
            }
        });
        return response()->json(['success' => true, 'settings' => $after]);
    }

    private function serializeAdminProposal(Proposal $proposal, bool $withDetails = false): array
    {
        $data = [
            'id' => $proposal->id,
            'tracking_code' => $proposal->tracking_code,
            'title' => $proposal->title,
            'status' => $proposal->status,
            'student' => $proposal->student ? ['id' => $proposal->student->id, 'name' => $proposal->student->name, 'email' => $proposal->student->email] : null,
            'supervisor' => $proposal->supervisor ? ['id' => $proposal->supervisor->id, 'name' => $proposal->supervisor->name, 'email' => $proposal->supervisor->email] : null,
            'academic_group' => $proposal->academicGroup?->name ?? $proposal->student?->academicGroup?->name ?? $proposal->student?->academic_group,
            'academic_group_id' => $proposal->academic_group_id,
            'created_at' => $proposal->created_at,
            'submitted_at' => $proposal->submitted_at,
            'approved_at' => $proposal->approved_at,
        ];
        if (!$withDetails) return $data;

        return $data + [
            'academic_semester' => $proposal->academic_semester,
            'academic_year' => $proposal->academic_year,
            'short_description' => $proposal->short_description,
            'objectives' => $proposal->objectives,
            'project_description' => $proposal->project_description,
            'methodology' => $proposal->methodology,
            'start_date' => $proposal->start_date?->toDateString(),
            'expected_end_date' => $proposal->expected_end_date?->toDateString(),
            'beneficiary_community' => $proposal->beneficiary_community,
            'required_facilities' => $proposal->required_facilities,
            'additional_explanations' => $proposal->additional_explanations,
            'revision_stage' => $proposal->revision_stage,
            'keywords' => $proposal->keywords->map(fn ($keyword) => $keyword->keyword)->values(),
            'approvals' => $proposal->approvals->map(fn ($approval) => [
                'id' => $approval->id,
                'stage' => $approval->stage,
                'decision' => $approval->decision,
                'comments' => $approval->comments,
                'reviewed_at' => $approval->reviewed_at,
                'reviewer' => $approval->reviewer ? ['id' => $approval->reviewer->id, 'name' => $approval->reviewer->name, 'email' => $approval->reviewer->email] : null,
            ])->values(),
            'files' => $proposal->files->map(fn ($file) => [
                'id' => $file->id,
                'original_name' => $file->original_name,
                'mime_type' => $file->mime_type,
                'file_size' => $file->file_size,
                'file_type' => $file->file_type,
                'created_at' => $file->created_at,
            ])->values(),
            'industry_events' => $proposal->industryEvents->map(fn ($event) => [
                'id' => $event->id,
                'actor_name' => $event->actor_name,
                'actor_role' => $event->actor_role,
                'event_type' => $event->event_type,
                'title' => $event->title,
                'description' => $event->description,
                'occurred_at' => $event->occurred_at,
                'related_party' => $event->related_party,
                'outcome' => $event->outcome,
                'administrative_status' => $event->administrative_status,
                'result_status' => $event->result_status,
            ])->values(),
        ];
    }

    public function users(Request $request)
    {
        $filters = $request->validate([
            'q' => ['nullable', 'string', 'max:150'],
            'role' => ['nullable', Rule::in(self::ROLES)],
            'group' => ['nullable', 'string', 'max:255'],
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:50'],
            'sort_by' => ['nullable', Rule::in(['name', 'email', 'role', 'academic_group', 'is_active', 'created_at', 'updated_at'])],
            'sort_direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ]);

        $query = User::query()
            ->where('is_anonymized', false)
            ->select([
                'id', 'name', 'email', 'role', 'roles', 'academic_group', 'academic_group_id',
                'is_active', 'created_at', 'updated_at',
            ]);

        if (!empty($filters['q'])) {
            $search = trim($filters['q']);
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('academic_group', 'like', "%{$search}%")
                    ->orWhereHas('studentProfile', fn ($profile) => $profile->where('academic_group', 'like', "%{$search}%"))
                    ->orWhereHas('managedAcademicGroups', fn ($managedGroup) => $managedGroup->where('academic_groups.name', 'like', "%{$search}%"));
            });
        }

        if (!empty($filters['role'])) {
            $role = $filters['role'];
            $query->where(function ($builder) use ($role) {
                $builder->where('role', $role)->orWhereJsonContains('roles', $role);
            });
        }

        if (!empty($filters['group'])) {
            $group = AcademicGroup::query()->where('name', $filters['group'])->first();

            if ($group) {
                $query->where(function ($builder) use ($group) {
                    $builder->where('academic_group_id', $group->id)
                        ->orWhere('academic_group', $group->name)
                        ->orWhereHas('studentProfile', fn ($profile) => $profile
                            ->where('academic_group_id', $group->id)
                            ->orWhere('academic_group', $group->name))
                        ->orWhereHas('managedAcademicGroups', fn ($managedGroup) => $managedGroup->where('academic_groups.id', $group->id));
                });
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        if (isset($filters['status'])) {
            $query->where('is_active', $filters['status'] === 'active');
        }

        $perPage = (int) ($filters['per_page'] ?? 12);
        $query->with([
            'studentProfile:user_id,academic_group,academic_group_id',
            'managedAcademicGroups:id,name,is_active',
        ]);
        $userSortColumns = [
            'name' => 'users.name',
            'email' => 'users.email',
            'role' => 'users.role',
            'academic_group' => 'users.academic_group',
            'is_active' => 'users.is_active',
            'created_at' => 'users.created_at',
            'updated_at' => 'users.updated_at',
        ];
        $userSortBy = $filters['sort_by'] ?? 'name';
        $userSortDirection = $filters['sort_direction'] ?? 'asc';
        if ($userSortBy === 'academic_group') {
            $query->orderBy(DB::raw("COALESCE((SELECT name FROM academic_groups WHERE academic_groups.id = users.academic_group_id), (SELECT COALESCE(academic_groups.name, student_profiles.academic_group) FROM student_profiles LEFT JOIN academic_groups ON academic_groups.id = student_profiles.academic_group_id WHERE student_profiles.user_id = users.id), users.academic_group)"), $userSortDirection);
        } else {
            $query->orderBy($userSortColumns[$userSortBy], $userSortDirection);
        }
        $query->orderBy('users.id');
        $users = $query->paginate($perPage)->withQueryString();
        $users->through(fn (User $user) => $this->serializeUser($user));

        return response()->json([
            'success' => true,
            'users' => $users->items(),
            'pagination' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                'per_page' => $users->perPage(),
                'total' => $users->total(),
            ],
        ]);
    }

    public function createUser(Request $request)
    {
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $request->merge([
            'name' => trim((string) $request->input('name')),
            'academic_group' => is_string($request->input('academic_group'))
                ? trim($request->input('academic_group'))
                : null,
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['required', 'string', 'distinct', Rule::in(self::ROLES)],
            'academic_group' => [
                'nullable',
                'string',
                'max:255',
                Rule::exists('academic_groups', 'name')->where(fn ($query) => $query->where('is_active', true)),
            ],
            'managed_group_ids' => ['sometimes', 'array'],
            'managed_group_ids.*' => ['required', 'integer', 'distinct', 'exists:academic_groups,id'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $roles = array_values(array_unique($validated['roles']));
        $this->assertCompatibleRoles($roles);
        $this->assertUniqueNormalizedEmail($validated['email']);
        $groupName = $validated['academic_group'] ?? null;
        if ($this->rolesRequireAcademicGroup($roles) && !$groupName) {
            throw ValidationException::withMessages(['academic_group' => ['برای نقش انتخاب‌شده باید گروه آموزشی صریحاً تعیین شود.']]);
        }
        $managedGroupIds = $validated['managed_group_ids'] ?? [];
        if (in_array('industry_liaison', $roles, true)) {
            if ($managedGroupIds === []) {
                throw ValidationException::withMessages(['managed_group_ids' => ['برای مسئول ارتباط با صنعت دست‌کم یک گروه مجاز انتخاب کنید.']]);
            }
            $managedGroupIds = $this->validateManagedGroupIds($managedGroupIds);
        } elseif ($managedGroupIds !== []) {
            throw ValidationException::withMessages(['managed_group_ids' => ['فقط حساب مسئول ارتباط با صنعت می‌تواند گروه‌های تحت مدیریت داشته باشد.']]);
        }

        $actor = $request->user();
        $user = DB::transaction(function () use ($validated, $roles, $actor, $groupName, $managedGroupIds) {
            $academicGroup = $groupName
                ? AcademicGroup::query()->where('name', $groupName)->where('is_active', true)->firstOrFail()
                : null;

            $user = User::create([
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'password' => $validated['password'],
                'role' => $roles[0],
                'roles' => $roles,
                'academic_group' => $academicGroup?->name,
                'academic_group_id' => $academicGroup?->id,
                'is_active' => $validated['is_active'] ?? true,
            ]);

            if ($managedGroupIds !== []) {
                $user->managedAcademicGroups()->sync($managedGroupIds);
            }

            if (in_array('student', $roles, true)) {
                $user->studentProfile()->updateOrCreate([], [
                    'academic_group' => $academicGroup->name,
                    'academic_group_id' => $academicGroup->id,
                ]);
            }

            app(RelationshipLifecycleService::class)->reconcileForUser(
                $user,
                array_values(array_unique([$academicGroup?->id, ...$managedGroupIds])),
            );

            $activity = ActivityLogger::record(
                $actor,
                'user.created',
                "حساب کاربری {$user->name} ایجاد شد.",
                'user',
                $user->id,
                $user->name,
                [
                    'roles' => $roles,
                    'academic_group_id' => $academicGroup?->id,
                    'managed_group_ids' => $managedGroupIds,
                ],
            );
            $this->notifyOtherAdmins($actor, 'حساب کاربری جدید ایجاد شد', "حساب کاربری {$user->name} ایجاد شد.", (int) $activity->id);

            return $user;
        });

        return response()->json([
            'success' => true,
            'message' => 'کاربر با موفقیت ایجاد شد.',
            'user' => $this->serializeUser($user),
        ], 201);
    }

    public function updateUser(Request $request, User $user)
    {
        abort_if($user->is_anonymized, 404);
        if ($this->isProtectedAdmin($user)) {
            throw ValidationException::withMessages([
                'user' => ['حساب مدیر اصلیِ پیکربندی‌شده از ویرایش، تغییر نقش، تغییر گروه و تغییر گذرواژه محافظت شده است.'],
            ]);
        }

        $normalized = ['email' => strtolower(trim((string) $request->input('email')))];
        if ($request->exists('academic_group') && is_string($request->input('academic_group'))) {
            $normalized['academic_group'] = trim($request->input('academic_group'));
        }
        $request->merge($normalized);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['required', 'string', 'distinct', Rule::in(self::ROLES)],
            'academic_group' => [
                'sometimes',
                'nullable',
                'string',
                'max:255',
                Rule::exists('academic_groups', 'name')->where(function ($query) use ($user) {
                    $query->where('is_active', true);
                    $currentGroup = $user->academicGroupName();

                    if ($currentGroup) {
                        $query->orWhere('name', $currentGroup);
                    }
                }),
            ],
            'managed_group_ids' => ['sometimes', 'array'],
            'managed_group_ids.*' => ['required', 'integer', 'distinct', 'exists:academic_groups,id'],
            'is_active' => ['required', 'boolean'],
            'password' => ['nullable', 'string', 'min:8', 'max:255'],
        ]);

        $roles = array_values(array_unique($validated['roles']));
        $this->assertCompatibleRoles($roles);
        $this->assertUniqueNormalizedEmail($validated['email'], (int) $user->id);
        $groupName = array_key_exists('academic_group', $validated)
            ? $validated['academic_group']
            : $user->academicGroupName();
        if ($this->rolesRequireAcademicGroup($roles) && !$groupName) {
            throw ValidationException::withMessages(['academic_group' => ['برای نقش انتخاب‌شده باید گروه آموزشی صریحاً تعیین شود.']]);
        }

        $managedGroupIds = $validated['managed_group_ids'] ?? null;
        if (in_array('industry_liaison', $roles, true)) {
            $managedGroupIds ??= $user->managedAcademicGroups()->pluck('academic_groups.id')->map(fn ($id) => (int) $id)->all();
            if ($managedGroupIds === []) {
                throw ValidationException::withMessages(['managed_group_ids' => ['برای مسئول ارتباط با صنعت دست‌کم یک گروه مجاز انتخاب کنید.']]);
            }
            $managedGroupIds = $this->validateManagedGroupIds($managedGroupIds, $user);
        } else {
            $managedGroupIds = [];
        }

        $wasActiveAdmin = $user->is_active && $user->hasRole('admin');
        $willRemainActiveAdmin = $validated['is_active'] && in_array('admin', $roles, true);
        if ($wasActiveAdmin && !$willRemainActiveAdmin && User::where('is_active', true)->get(['role', 'roles'])->filter(fn (User $candidate) => $candidate->hasRole('admin'))->count() <= 1) {
            throw ValidationException::withMessages([
                'roles' => ['برای غیرفعال‌کردن یا حذف نقش آخرین مدیر سامانه، ابتدا مدیر فعال دیگری تعیین کنید.'],
            ]);
        }

        $actor = $request->user();
        $shouldRevokeTokens = !$validated['is_active']
            || $user->roleNames() !== $roles
            || !empty($validated['password']);
        $oldState = [
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->roleNames(),
            'academic_group' => $user->academicGroupName(),
            'managed_group_ids' => $user->managedAcademicGroups()->pluck('academic_groups.id')->map(fn ($id) => (int) $id)->all(),
            'is_active' => $user->is_active,
        ];
        $oldRelatedGroupIds = array_filter([
            $user->academic_group_id,
            $oldState['academic_group'],
            $user->studentProfile()->value('academic_group_id'),
            $user->studentProfile()->value('academic_group'),
            ...$oldState['managed_group_ids'],
        ]);

        DB::transaction(function () use ($user, $validated, $roles, $actor, $oldState, $oldRelatedGroupIds, $shouldRevokeTokens, $groupName, $managedGroupIds) {
            $academicGroup = $groupName
                ? AcademicGroup::query()->where('name', $groupName)->firstOrFail()
                : null;

            $user->name = trim($validated['name']);
            $user->email = strtolower(trim($validated['email']));
            $user->academic_group = $academicGroup?->name;
            $user->academic_group_id = $academicGroup?->id;
            $user->is_active = $validated['is_active'];
            $user->assignRoles($roles);

            if (!empty($validated['password'])) {
                $user->password = $validated['password'];
            }
            $user->save();

            if (in_array('student', $roles, true)) {
                $user->studentProfile()->updateOrCreate([], [
                    'academic_group' => $academicGroup?->name,
                    'academic_group_id' => $academicGroup?->id,
                ]);
            }

            $user->managedAcademicGroups()->sync($managedGroupIds);
            app(RelationshipLifecycleService::class)->reconcileForUser(
                $user,
                array_values(array_unique([
                    ...$oldRelatedGroupIds,
                    $academicGroup?->id,
                    $academicGroup?->name,
                    ...$managedGroupIds,
                ])),
            );

            if ($shouldRevokeTokens) {
                $user->tokens()->delete();
            }

            $newState = [
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $roles,
                'academic_group' => $user->academic_group,
                'managed_group_ids' => $managedGroupIds,
                'is_active' => $user->is_active,
            ];
            $changedFields = [];
            foreach ($newState as $field => $value) {
                if ($oldState[$field] !== $value) {
                    $changedFields[] = $field;
                }
            }
            if (! empty($validated['password'])) {
                $changedFields[] = 'password';
            }

            if ($changedFields !== []) {
                $activity = ActivityLogger::record(
                    $actor,
                    'user.updated',
                    'اطلاعات حساب کاربری به‌روزرسانی شد.',
                    'user',
                    $user->id,
                    'حساب کاربری',
                    ['fields' => $changedFields],
                );
                $this->notifyOtherAdmins($actor, 'حساب کاربری ویرایش شد', 'اطلاعات یک حساب کاربری به‌روزرسانی شد.', (int) $activity->id);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'اطلاعات کاربر ذخیره شد.',
            'user' => $this->serializeUser($user->fresh()),
        ]);
    }

    public function deleteUser(Request $request, User $user)
    {
        $this->assertSystemAdmin($request);
        abort_if($user->is_anonymized, 404);

        if ((int) $request->user()->id === (int) $user->id) {
            throw ValidationException::withMessages(['user' => ['مدیر واردشده نمی‌تواند حساب خودش را حذف یا غیرفعال کند.']]);
        }
        if ($this->isProtectedAdmin($user)) {
            throw ValidationException::withMessages(['user' => ['حساب مدیر اصلیِ پیکربندی‌شده محافظت شده و قابل حذف یا غیرفعال‌سازی نیست.']]);
        }

        $result = DB::transaction(function () use ($request, $user) {
            $target = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();
            if ($this->isProtectedAdmin($target)) {
                throw ValidationException::withMessages(['user' => ['حساب مدیر اصلیِ پیکربندی‌شده محافظت شده است.']]);
            }

            $relatedGroupIds = array_filter([
                $target->academic_group_id,
                $target->academic_group,
                $target->studentProfile()->value('academic_group_id'),
                $target->studentProfile()->value('academic_group'),
                ...$target->managedAcademicGroups()->pluck('academic_groups.id')->all(),
            ]);
            app(RelationshipLifecycleService::class)->reconcileForUser($target, $relatedGroupIds);

            $dependencies = [
                'student_profile' => $target->studentProfile()->count(),
                'submitted_proposals' => $target->submittedProposals()->count(),
                'supervised_proposals' => $target->supervisedProposals()->count(),
                'relationship_instances' => DB::table('relationship_instances')
                    ->where('participant_low_id', $target->id)
                    ->orWhere('participant_high_id', $target->id)
                    ->count(),
                'review_records' => $target->proposalReviews()->count(),
                'uploaded_files' => $target->uploadedFiles()->count(),
                'managed_groups' => $target->managedAcademicGroups()->count(),
                'administrative_events' => Schema::hasTable('proposal_industry_events')
                    ? DB::table('proposal_industry_events')->where('actor_id', $target->id)->count()
                    : 0,
                'actor_history' => ActivityLog::query()->where('actor_id', $target->id)->count(),
                'target_history' => ActivityLog::query()
                    ->whereIn('target_type', ['user', User::class])
                    ->where('target_id', $target->id)
                    ->count(),
            ];
            $hasHistory = collect($dependencies)->sum() > 0;
            $isAdminAccount = $target->hasRole('admin');

            if ($isAdminAccount && $target->is_active) {
                $activeAdmins = User::query()
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->get(['id', 'role', 'roles'])
                    ->filter(fn (User $candidate) => $candidate->hasRole('admin'))
                    ->count();
                if ($activeAdmins <= 1) {
                    throw ValidationException::withMessages(['user' => ['حذف آخرین مدیر فعال ممکن نیست؛ ابتدا مدیر فعال دیگری تعیین کنید.']]);
                }
            }

            $mode = $hasHistory || $isAdminAccount ? 'deactivated' : 'deleted';
            if ($mode === 'deactivated') {
                $target->is_active = false;
                $target->save();
                app(RelationshipLifecycleService::class)->reconcileForUser($target, $relatedGroupIds);
                $target->tokens()->delete();
                $activity = ActivityLogger::record(
                    $request->user(),
                    'user.deactivated',
                    "حساب {$target->name} به‌جای حذف فیزیکی غیرفعال شد تا سوابق وابسته حفظ شوند.",
                    'user',
                    $target->id,
                    $target->name,
                    ['mode' => $mode, 'dependencies' => $dependencies],
                );
                $this->notifyOtherAdmins($request->user(), 'حساب کاربری غیرفعال شد', "حساب {$target->name} غیرفعال شد.", (int) $activity->id);
            } else {
                // Sessions and reset tokens are transient credentials, not audit history.
                if (\Illuminate\Support\Facades\Schema::hasTable('sessions')) {
                    DB::table('sessions')->where('user_id', $target->id)->delete();
                }
                if (\Illuminate\Support\Facades\Schema::hasTable('password_reset_tokens')) {
                    DB::table('password_reset_tokens')->where('email', $target->email)->delete();
                }
                $target->tokens()->delete();
                $activity = ActivityLogger::record(
                    $request->user(),
                    'user.deleted',
                    "حساب بدون وابستگی «{$target->name}» حذف فیزیکی شد.",
                    'user',
                    $target->id,
                    $target->name,
                    ['mode' => $mode, 'dependencies' => $dependencies],
                );
                $this->notifyOtherAdmins($request->user(), 'حساب کاربری حذف شد', "حساب {$target->name} حذف شد.", (int) $activity->id);
                $target->delete();
            }

            return ['mode' => $mode, 'dependencies' => $dependencies];
        });

        return response()->json([
            'success' => true,
            'mode' => $result['mode'],
            'dependencies' => $result['dependencies'],
            'message' => $result['mode'] === 'deleted'
                ? 'حساب بدون سابقه وابسته حذف شد و رویداد حسابرسی ثبت شد.'
                : 'به‌دلیل وجود سوابق، حساب غیرفعال شد و اطلاعات دانشگاهی و تاریخی حفظ شدند.',
        ]);
    }

    public function groups()
    {
        $groups = AcademicGroup::query()
            ->with(['industryLiaisons' => fn ($query) => $query->where('is_anonymized', false)])
            ->orderBy('name')
            ->get()
            ->map(function (AcademicGroup $group) {
                $usersCount = User::query()
                    ->where('is_anonymized', false)
                    ->where(function ($query) use ($group) {
                        $query->where('academic_group_id', $group->id)
                            ->orWhere('academic_group', $group->name)
                            ->orWhereHas('studentProfile', fn ($profile) => $profile
                                ->where('academic_group_id', $group->id)
                                ->orWhere('academic_group', $group->name))
                            ->orWhereHas('managedAcademicGroups', fn ($managedGroup) => $managedGroup->where('academic_groups.id', $group->id));
                    })
                    ->count();

                return [
                    'id' => $group->id,
                    'name' => $group->name,
                    'is_active' => $group->is_active,
                    'users_count' => $usersCount,
                    'industry_liaisons' => $group->industryLiaisons
                        ->filter(fn (User $user) => $user->hasRole('industry_liaison'))
                        ->map(fn (User $user) => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'is_active' => (bool) $user->is_active])
                        ->values(),
                    'created_at' => $group->created_at,
                ];
            });

        return response()->json(['success' => true, 'groups' => $groups]);
    }

    public function createGroup(Request $request)
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150', 'unique:academic_groups,name'],
        ]);
        $this->assertUniqueNormalizedGroup($validated['name']);

        $group = DB::transaction(function () use ($validated, $request) {
            $group = AcademicGroup::create([
                'name' => trim($validated['name']),
                'is_active' => true,
            ]);
            $activity = ActivityLogger::record(
                $request->user(),
                'group.created',
                "گروه آموزشی «{$group->name}» ایجاد شد.",
                'academic_group',
                $group->id,
                $group->name,
            );
            $this->notifyOtherAdmins($request->user(), 'گروه آموزشی ایجاد شد', "گروه آموزشی «{$group->name}» ایجاد شد.", (int) $activity->id);
            return $group;
        });

        return response()->json([
            'success' => true,
            'message' => 'گروه آموزشی ایجاد شد.',
            'group' => ['id' => $group->id, 'name' => $group->name, 'is_active' => $group->is_active],
        ], 201);
    }

    public function updateGroup(Request $request, AcademicGroup $group)
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150', Rule::unique('academic_groups', 'name')->ignore($group->id)],
            'is_active' => ['required', 'boolean'],
        ]);
        $this->assertUniqueNormalizedGroup($validated['name'], (int) $group->id);

        if (
            (int) $group->id === self::CANONICAL_ACADEMIC_GROUP_ID
            && trim($validated['name']) !== self::CANONICAL_ACADEMIC_GROUP_NAME
        ) {
            throw ValidationException::withMessages([
                'name' => ['نام گروه اصلی باید دقیقاً «مهندسی حرفه ای نرم افزار» باقی بماند.'],
            ]);
        }

        if (
            (int) $group->id === self::CANONICAL_ACADEMIC_GROUP_ID
            && !$validated['is_active']
        ) {
            throw ValidationException::withMessages([
                'is_active' => ['گروه اصلی باید فعال باقی بماند.'],
            ]);
        }

        $before = ['name' => $group->name, 'is_active' => $group->is_active];
        DB::transaction(function () use ($group, $validated, $request, $before) {
            $newName = trim($validated['name']);
            if ($newName !== $group->name) {
                User::where('academic_group', $group->name)->update(['academic_group' => $newName]);
                \App\Models\StudentProfile::where('academic_group', $group->name)->update(['academic_group' => $newName]);
            }
            $group->name = $newName;
            $group->is_active = $validated['is_active'];
            $group->save();
            app(RelationshipLifecycleService::class)->reconcileForGroups([$group->id]);
            $after = ['name' => $group->name, 'is_active' => $group->is_active];
            if ($before !== $after) {
                $activity = ActivityLogger::record(
                    $request->user(),
                    'group.updated',
                    "گروه آموزشی «{$group->name}» ویرایش شد.",
                    'academic_group',
                    $group->id,
                    $group->name,
                    ['before' => $before, 'after' => $after],
                );
                $this->notifyOtherAdmins($request->user(), 'گروه آموزشی ویرایش شد', "گروه آموزشی «{$group->name}» ویرایش شد.", (int) $activity->id);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'گروه آموزشی به‌روزرسانی شد.',
            'group' => ['id' => $group->id, 'name' => $group->name, 'is_active' => $group->is_active],
        ]);
    }

    public function deleteGroup(Request $request, AcademicGroup $group)
    {
        $this->assertSystemAdmin($request);

        if ((int) $group->id === self::CANONICAL_ACADEMIC_GROUP_ID
            || $group->name === self::CANONICAL_ACADEMIC_GROUP_NAME) {
            throw ValidationException::withMessages(['group' => ['گروه اصلی «مهندسی حرفه ای نرم افزار» باید حفظ شود.']]);
        }

        $result = DB::transaction(function () use ($request, $group) {
            $target = AcademicGroup::query()->whereKey($group->id)->lockForUpdate()->firstOrFail();
            if ((int) $target->id === self::CANONICAL_ACADEMIC_GROUP_ID
                || $target->name === self::CANONICAL_ACADEMIC_GROUP_NAME) {
                throw ValidationException::withMessages(['group' => ['گروه اصلی «مهندسی حرفه ای نرم افزار» باید حفظ شود.']]);
            }

            $references = [
                'user_group_ids' => User::query()->where('academic_group_id', $target->id)->count(),
                'user_group_names' => User::query()->where('academic_group', $target->name)->count(),
                'profile_group_ids' => \App\Models\StudentProfile::query()->where('academic_group_id', $target->id)->count(),
                'profile_group_names' => \App\Models\StudentProfile::query()->where('academic_group', $target->name)->count(),
                'proposals' => Proposal::query()->where('academic_group_id', $target->id)->count(),
                'relationship_instances' => DB::table('relationship_instances')->where('academic_group_id', $target->id)->count(),
                'industry_liaison_links' => DB::table('industry_liaison_academic_group')->where('academic_group_id', $target->id)->count(),
            ];

            if (collect($references)->sum() > 0) {
                return ['blocked' => true, 'references' => $references, 'name' => $target->name];
            }

            $activity = ActivityLogger::record(
                $request->user(),
                'group.deleted',
                "گروه آموزشی بدون وابستگی فعال «{$target->name}» حذف شد.",
                'academic_group',
                $target->id,
                $target->name,
                ['references' => $references],
            );
            $this->notifyOtherAdmins($request->user(), 'گروه آموزشی حذف شد', "گروه آموزشی «{$target->name}» حذف شد.", (int) $activity->id);
            $target->delete();

            return ['blocked' => false, 'references' => $references, 'name' => $target->name];
        });

        if ($result['blocked']) {
            return response()->json([
                'success' => false,
                'message' => "حذف گروه «{$result['name']}» انجام نشد؛ ابتدا وابستگی‌های معتبر را تعیین تکلیف کنید. کاربران، پروفایل‌ها، پروپوزال‌ها و پیوندهای مسئول ارتباط با صنعت حفظ شده‌اند.",
                'references' => $result['references'],
            ], 409);
        }

        return response()->json([
            'success' => true,
            'message' => 'گروه بدون وابستگی حذف شد و رویداد حسابرسی ثبت گردید.',
            'references' => $result['references'],
        ]);
    }

    public function activity(Request $request)
    {
        $validated = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:50'],
            'q' => ['nullable', 'string', 'max:150'],
            'action' => ['nullable', 'string', 'max:80'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $query = ActivityLog::query()->with('actor:id,name')->latest('created_at');
        if (!empty($validated['action'])) $query->where('action', $validated['action']);
        if (!empty($validated['from'])) $query->whereDate('created_at', '>=', $validated['from']);
        if (!empty($validated['to'])) $query->whereDate('created_at', '<=', $validated['to']);
        if (!empty($validated['q'])) {
            $search = trim($validated['q']);
            $query->where(function ($builder) use ($search) {
                $builder->where('description', 'like', "%{$search}%")
                    ->orWhere('target_label', 'like', "%{$search}%")
                    ->orWhere('action', 'like', "%{$search}%");
            });
        }

        $logs = $query->paginate((int) ($validated['per_page'] ?? 20))->withQueryString();
        $logs->through(fn (ActivityLog $log) => $this->serializeActivity($log));

        return response()->json([
            'success' => true,
            'activities' => $logs->items(),
            'pagination' => [
                'current_page' => $logs->currentPage(),
                'last_page' => $logs->lastPage(),
                'per_page' => $logs->perPage(),
                'total' => $logs->total(),
            ],
        ]);
    }

    private function serializeUser(User $user): array
    {
        $user->loadMissing('managedAcademicGroups:id,name,is_active');
        $managedGroups = $user->managedAcademicGroups->map(fn (AcademicGroup $group) => [
            'id' => (int) $group->id,
            'name' => $group->name,
            'is_active' => (bool) $group->is_active,
        ])->values();

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'roles' => $user->roleNames(),
            'academic_group' => $user->academicGroupName(),
            'academic_group_id' => $user->academicGroupId(),
            'managed_groups' => $managedGroups,
            'managed_group_ids' => $managedGroups->pluck('id')->all(),
            'is_active' => (bool) $user->is_active,
            'is_protected' => $this->isProtectedAdmin($user),
            'created_at' => $user->created_at,
            'updated_at' => $user->updated_at,
        ];
    }

    private function serializeActivity(ActivityLog $log): array
    {
        return [
            'id' => $log->id,
            'action' => $log->action,
            'description' => $log->description,
            'target_type' => $log->target_type,
            'target_id' => $log->target_id,
            'target_label' => $log->target_label,
            'actor' => $log->actor ? ['id' => $log->actor->id, 'name' => $log->actor->name] : null,
            'metadata' => $log->metadata ?? [],
            'created_at' => $log->created_at,
        ];
    }
}

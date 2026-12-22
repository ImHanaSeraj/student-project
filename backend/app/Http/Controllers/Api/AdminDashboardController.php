<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\ActivityLog;
use App\Models\Proposal;
use App\Models\User;
use App\Support\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdminDashboardController extends Controller
{
    private const ROLES = User::ROLES;
    private const CANONICAL_ACADEMIC_GROUP_ID = 1;
    private const DUPLICATE_ACADEMIC_GROUP_ID = 3;
    private const PROPOSAL_RESET_CONFIRMATION = 'RESET NON-REJECTED PROPOSALS';

    public function overview()
    {
        $roleCounts = array_fill_keys(self::ROLES, 0);
        foreach (User::query()->select(['role', 'roles'])->cursor() as $user) {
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
                'users' => User::count(),
                'active_users' => User::where('is_active', true)->count(),
                'inactive_users' => User::where('is_active', false)->count(),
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
            $proposalIds = $lockedProposals
                ->reject(fn (Proposal $proposal) => $proposal->status === 'rejected')
                ->pluck('id')
                ->values();
            $filePaths = DB::table('proposal_files')
                ->whereIn('proposal_id', $proposalIds)
                ->pluck('file_path')
                ->all();

            $counts = [
                'proposals' => $proposalIds->count(),
                'preserved_final_rejections' => $lockedProposals->where('status', 'rejected')->count(),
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

            ActivityLogger::record(
                $request->user(),
                'admin.proposals.reset',
                'مدیر سامانه پروپوزال‌های غیرردنهایی را بازنشانی کرد؛ ردهای نهایی و سوابق وابسته حفظ شدند.',
                'proposal_reset',
                null,
                null,
                $counts,
            );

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
                    'file_path' => $filePath,
                    'exception' => $exception->getMessage(),
                ]);
            }
        }

        unset($summary['file_paths']);

        return response()->json([
            'success' => true,
            'message' => 'پروپوزال‌های غیرردنهایی و داده‌های وابسته حذف شدند؛ پروپوزال‌های ردشده نهایی، سوابق بررسی، توضیحات و فایل‌های آن‌ها حفظ شدند. حساب‌ها، نقش‌ها، پروفایل‌ها، گروه‌ها و گزارش‌های حسابرسی نامرتبط نیز حفظ شدند.',
            'deleted' => $summary,
            'file_cleanup_pending' => $fileCleanupPending,
        ]);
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
        ]);

        $query = User::query()->select([
            'id', 'name', 'email', 'role', 'roles', 'academic_group', 'academic_group_id',
            'is_active', 'created_at', 'updated_at',
        ]);

        if (!empty($filters['q'])) {
            $search = trim($filters['q']);
            $query->where(function ($builder) use ($search) {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('academic_group', 'like', "%{$search}%")
                    ->orWhereHas('studentProfile', fn ($profile) => $profile->where('academic_group', 'like', "%{$search}%"));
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
                            ->orWhere('academic_group', $group->name));
                });
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        if (isset($filters['status'])) {
            $query->where('is_active', $filters['status'] === 'active');
        }

        $perPage = (int) ($filters['per_page'] ?? 12);
        $users = $query->with('studentProfile:user_id,academic_group,academic_group_id')->orderBy('name')->paginate($perPage)->withQueryString();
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

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'max:255'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['required', 'string', 'distinct', Rule::in(self::ROLES)],
            'academic_group' => [
                'required',
                'string',
                'max:255',
                Rule::exists('academic_groups', 'name')->where(fn ($query) => $query->where('is_active', true)),
            ],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $roles = array_values(array_unique($validated['roles']));
        $actor = $request->user();
        $user = DB::transaction(function () use ($validated, $roles, $actor) {
            $academicGroup = AcademicGroup::query()
                ->where('name', $validated['academic_group'])
                ->where('is_active', true)
                ->firstOrFail();

            $user = User::create([
                'name' => trim($validated['name']),
                'email' => strtolower(trim($validated['email'])),
                'password' => $validated['password'],
                'role' => $roles[0],
                'roles' => $roles,
                'academic_group' => $academicGroup->name,
                'academic_group_id' => $academicGroup->id,
                'is_active' => $validated['is_active'] ?? true,
            ]);

            if (in_array('student', $roles, true)) {
                $user->studentProfile()->updateOrCreate([], [
                    'academic_group' => $academicGroup->name,
                    'academic_group_id' => $academicGroup->id,
                ]);
            }

            ActivityLogger::record(
                $actor,
                'user.created',
                "حساب کاربری {$user->name} ایجاد شد.",
                'user',
                $user->id,
                $user->name,
                ['roles' => $roles],
            );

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
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['required', 'string', 'distinct', Rule::in(self::ROLES)],
            'academic_group' => [
                'required',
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
            'is_active' => ['required', 'boolean'],
            'password' => ['nullable', 'string', 'min:8', 'max:255'],
        ]);

        $roles = array_values(array_unique($validated['roles']));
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
            'is_active' => $user->is_active,
        ];

        DB::transaction(function () use ($user, $validated, $roles, $actor, $oldState, $shouldRevokeTokens) {
            $academicGroup = AcademicGroup::query()
                ->where('name', $validated['academic_group'])
                ->firstOrFail();

            $user->name = trim($validated['name']);
            $user->email = strtolower(trim($validated['email']));
            $user->academic_group = $academicGroup->name;
            $user->academic_group_id = $academicGroup->id;
            $user->is_active = $validated['is_active'];
            $user->assignRoles($roles);

            if (!empty($validated['password'])) {
                $user->password = $validated['password'];
                $user->save();
            } else {
                $user->save();
            }

            if (in_array('student', $roles, true) || $user->studentProfile()->exists()) {
                $user->studentProfile()->updateOrCreate([], [
                    'academic_group' => $academicGroup->name,
                    'academic_group_id' => $academicGroup->id,
                ]);
            }

            if ($shouldRevokeTokens) {
                $user->tokens()->delete();
            }

            $newState = [
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $roles,
                'academic_group' => $user->academic_group,
                'is_active' => $user->is_active,
            ];
            if ($oldState !== $newState) {
                ActivityLogger::record(
                    $actor,
                    'user.updated',
                    "اطلاعات حساب {$user->name} به‌روزرسانی شد.",
                    'user',
                    $user->id,
                    $user->name,
                    ['before' => $oldState, 'after' => $newState],
                );
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'اطلاعات کاربر ذخیره شد.',
            'user' => $this->serializeUser($user->fresh()),
        ]);
    }

    public function groups()
    {
        $groups = AcademicGroup::query()->orderBy('name')->get()
            ->map(function (AcademicGroup $group) {
                $usersCount = User::query()
                    ->where(function ($query) use ($group) {
                        $query->where('academic_group_id', $group->id)
                            ->orWhere('academic_group', $group->name)
                            ->orWhereHas('studentProfile', fn ($profile) => $profile
                                ->where('academic_group_id', $group->id)
                                ->orWhere('academic_group', $group->name));
                    })
                    ->count();

                return [
                    'id' => $group->id,
                    'name' => $group->name,
                    'is_active' => $group->is_active,
                    'users_count' => $usersCount,
                    'created_at' => $group->created_at,
                ];
            });

        return response()->json(['success' => true, 'groups' => $groups]);
    }

    public function createGroup(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150', 'unique:academic_groups,name'],
        ]);

        $group = DB::transaction(function () use ($validated, $request) {
            $group = AcademicGroup::create([
                'name' => trim($validated['name']),
                'is_active' => true,
            ]);
            ActivityLogger::record(
                $request->user(),
                'group.created',
                "گروه آموزشی «{$group->name}» ایجاد شد.",
                'academic_group',
                $group->id,
                $group->name,
            );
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
        $validated = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:150', Rule::unique('academic_groups', 'name')->ignore($group->id)],
            'is_active' => ['required', 'boolean'],
        ]);

        if (
            (int) $group->id === self::CANONICAL_ACADEMIC_GROUP_ID
            && trim($validated['name']) !== 'مهندسی حرفه ای نرم افزار'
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

        if (
            (int) $group->id === self::DUPLICATE_ACADEMIC_GROUP_ID
            && $validated['is_active']
        ) {
            throw ValidationException::withMessages([
                'is_active' => ['گروه تکراری با شناسه ۳ باید غیرفعال باقی بماند.'],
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
            ActivityLogger::record(
                $request->user(),
                'group.updated',
                "گروه آموزشی «{$group->name}» ویرایش شد.",
                'academic_group',
                $group->id,
                $group->name,
                ['before' => $before, 'after' => ['name' => $group->name, 'is_active' => $group->is_active]],
            );
        });

        return response()->json([
            'success' => true,
            'message' => 'گروه آموزشی به‌روزرسانی شد.',
            'group' => ['id' => $group->id, 'name' => $group->name, 'is_active' => $group->is_active],
        ]);
    }

    public function activity(Request $request)
    {
        $validated = $request->validate([
            'page' => ['nullable', 'integer', 'min:1'],
            'per_page' => ['nullable', 'integer', 'min:5', 'max:50'],
            'q' => ['nullable', 'string', 'max:150'],
        ]);

        $query = ActivityLog::query()->with('actor:id,name')->latest('created_at');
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
        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'role' => $user->role,
            'roles' => $user->roleNames(),
            'academic_group' => $user->academicGroupName(),
            'academic_group_id' => $user->academicGroupId(),
            'is_active' => (bool) $user->is_active,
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

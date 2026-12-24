<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\User;
use App\Models\Proposal;
use App\Services\Messaging\RelationshipLifecycleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AcademicStaffController extends Controller
{
    /**
     * Get academic groups managed by the authenticated industry liaison.
     */
    private function managedGroupIds(User $liaison)
    {
        return $liaison->managedAcademicGroups()
            ->where('academic_groups.is_active', true)
            ->pluck('academic_groups.id');
    }

    /**
     * Match a student profile group first, falling back to the legacy user
     * group only when the profile has no group assigned.
     */
    private function whereStudentAcademicGroups($query, $groupIds)
    {
        return $query->where(function ($proposalScope) use ($groupIds) {
            // The proposal group is frozen when submitted; changing a student's
            // profile later must not move an existing case to another liaison.
            $proposalScope
                ->whereIn('academic_group_id', $groupIds)
                ->orWhere(function ($legacyScope) use ($groupIds) {
                    $legacyScope
                        ->whereNull('academic_group_id')
                        ->whereHas('student', function ($studentQuery) use ($groupIds) {
                            $studentQuery
                                ->whereHas('studentProfile', function ($profileQuery) use ($groupIds) {
                                    $profileQuery->whereIn('academic_group_id', $groupIds);
                                })
                                ->orWhere(function ($fallbackQuery) use ($groupIds) {
                                    $fallbackQuery
                                        ->whereIn('academic_group_id', $groupIds)
                                        ->whereDoesntHave('studentProfile', function ($profileQuery) {
                                            $profileQuery->whereNotNull('academic_group_id');
                                        });
                                });
                        });
                });
        });
    }

    /**
     * Check whether the authenticated user is an industry liaison.
     */
    private function ensureIndustryLiaison(User $liaison): void
    {
        if (!$liaison->hasRole('industry_liaison')) {
            abort(response()->json([
                'success' => false,
                'message' => 'فقط مسئول ارتباط با صنعت به این بخش دسترسی دارد.',
            ], 403));
        }
    }

    /**
     * Find a group that belongs to the authenticated industry liaison.
     */
    private function resolveManagedGroup(User $liaison, array $validated)
    {
        $groups = $liaison->managedAcademicGroups()
            ->where('academic_groups.is_active', true);

        if (!empty($validated['academic_group_id'])) {
            $group = $groups
                ->where('academic_groups.id', $validated['academic_group_id'])
                ->first();
        } elseif (!empty($validated['academic_group'])) {
            $group = $groups
                ->where('academic_groups.name', $validated['academic_group'])
                ->first();
        } else {
            $group = null;
        }

        if (!$group) {
            throw ValidationException::withMessages([
                'academic_group' => [
                    'این گروه آموزشی در فهرست گروه‌های تحت مدیریت شما قرار ندارد.',
                ],
            ]);
        }

        return $group;
    }

    /**
     * Find staff belonging to groups managed by the liaison.
     * Role filtering is done through hasAnyRole to support multiple roles.
     */
    private function findManagedStaff(User $liaison, int $id): User
    {
        $groupIds = $this->managedGroupIds($liaison);

        $staff = User::query()
            ->whereIn('academic_group_id', $groupIds)
            ->find($id);

        if (!$staff || !$staff->hasAnyRole('supervisor', 'department_head')) {
            abort(response()->json([
                'success' => false,
                'message' => 'کارمند آموزشی موردنظر در گروه‌های تحت مدیریت شما یافت نشد.',
            ], 404));
        }

        return $staff;
    }

    /**
     * Normalize role input and keep the legacy role column synchronized.
     */
    private function normalizeRoles(array $validated, ?User $staff = null): array
    {
        if (array_key_exists('roles', $validated)) {
            $roles = $validated['roles'];
        } elseif (array_key_exists('role', $validated)) {
            $roles = [$validated['role']];
        } elseif ($staff) {
            $roles = $staff->roles ?? [$staff->role];
        } else {
            $roles = [];
        }

        $roles = array_values(array_unique($roles));

        if (empty($roles)) {
            throw ValidationException::withMessages([
                'roles' => ['حداقل یک نقش باید انتخاب شود.'],
            ]);
        }

        return $roles;
    }

    /**
     * Display supervisors and department heads managed by the liaison.
     */
    public function index(Request $request)
    {
        $liaison = $request->user();
        $this->ensureIndustryLiaison($liaison);

        $validated = $request->validate([
            'role' => [
                'nullable',
                Rule::in(['supervisor', 'department_head']),
            ],
            'academic_group' => [
                'nullable',
                'string',
                'max:255',
            ],
        ]);

        $groupIds = $this->managedGroupIds($liaison);
        $staffQuery = User::query()
            ->whereIn('academic_group_id', $groupIds)
            ->orderBy('name');

        if (!empty($validated['academic_group'])) {
            $requestedGroupId = AcademicGroup::query()
                ->where('name', $validated['academic_group'])
                ->value('id');

            if (!$requestedGroupId || !$groupIds->contains($requestedGroupId)) {
                $staffQuery->whereRaw('1 = 0');
            } else {
                $staffQuery->where('academic_group_id', $requestedGroupId);
            }
        }

        $staff = $staffQuery
            ->with('academicGroup:id,name')
            ->get([
                'id',
                'name',
                'email',
                'role',
                'roles',
                'academic_group',
                'academic_group_id',
                'is_active',
                'created_at',
            ])
            ->map(function ($user) {
                $user->setAttribute('academic_group', $user->academicGroup?->name ?: $user->academic_group);
                return $user;
            })
            ->filter(function ($user) use ($validated) {
                if (!$user->hasAnyRole('supervisor', 'department_head')) {
                    return false;
                }

                if (
                    !empty($validated['role']) &&
                    !$user->hasRole($validated['role'])
                ) {
                    return false;
                }


                return true;
            })
            ->values();

        return response()->json([
            'success' => true,
            'staff' => $staff,
        ]);
    }

    /**
     * Get active supervisors available to the authenticated student.
     */
    public function supervisorsForStudent(Request $request)
    {
        $student = $request->user();

        if (!$student->hasRole('student')) {
            return response()->json([
                'success' => false,
                'message' => 'فقط دانشجویان می‌توانند به این فهرست دسترسی داشته باشند.',
            ], 403);
        }

        $studentProfile = $student->studentProfile;
        $academicGroupId = $studentProfile?->academic_group_id
            ?: $student->academic_group_id;
        $academicGroup = $academicGroupId
            ? AcademicGroup::query()->find($academicGroupId)
            : null;

        if (!$academicGroup) {
            return response()->json([
                'success' => false,
                'message' => 'لطفاً ابتدا اطلاعات گروه آموزشی خود را تکمیل کنید.',
            ], 422);
        }

        $supervisors = User::query()
            ->with('academicGroup:id,name')
            ->where('is_active', true)
            ->where('academic_group_id', $academicGroup->id)
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'email',
                'academic_group',
                'academic_group_id',
                'role',
                'roles',
            ])
            ->filter(function ($user) {
                return $user->hasRole('supervisor');
            })
            ->map(function ($user) {
                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'academic_group' => $user->academicGroup?->name ?: $user->academic_group,
                    'academic_group_id' => $user->academic_group_id,
                ];
            })
            ->values();

        return response()->json([
            'success' => true,
            'academic_group' => $academicGroup->name,
            'academic_group_id' => $academicGroup->id,
            'supervisors' => $supervisors,
        ]);
    }

    /**
     * Display approved proposals belonging to the liaison's managed groups.
     */
    public function approvedProposals(Request $request)
    {
        $liaison = $request->user();
        $this->ensureIndustryLiaison($liaison);

        $groupIds = $this->managedGroupIds($liaison);

        $proposals = $this->whereStudentAcademicGroups(
            Proposal::with([
                'student:id,name,email',
                'student.studentProfile:id,user_id,student_id,academic_group,academic_group_id',
                'student.studentProfile.academicGroup:id,name',
                'student.academicGroup:id,name',
                'supervisor:id,name,email',
                'academicGroup:id,name',
                'keywords',
                'approvals.reviewer:id,name,role',
                'industryEvents',
            ])
                ->where('status', 'approved')
                ->whereNotNull('approved_at')
                ->whereHas('industryEvents', fn ($events) => $events->where('event_type', 'referral')),
            $groupIds,
        )->latest('approved_at')->get();

        return response()->json([
            'success' => true,
            'message' => 'فهرست پروپوزال‌های تأییدشده با موفقیت دریافت شد.',
            'total' => $proposals->count(),
            'proposals' => $proposals,
        ]);
    }

    /**
     * Create a supervisor or department head account.
     * A user can have both roles simultaneously.
     */
    public function store(Request $request)
    {
        $liaison = $request->user();
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);
        $this->ensureIndustryLiaison($liaison);

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                'unique:users,email',
            ],
            'password' => [
                'required',
                'string',
                'min:8',
            ],
            'role' => [
                'nullable',
                Rule::in(['supervisor', 'department_head']),
                'required_without:roles',
            ],
            'roles' => [
                'nullable',
                'array',
                'required_without:role',
                'min:1',
            ],
            'roles.*' => [
                'required',
                Rule::in(['supervisor', 'department_head']),
                'distinct',
            ],
            'academic_group_id' => [
                'required_without:academic_group',
                'nullable',
                'integer',
            ],
            'academic_group' => [
                'required_without:academic_group_id',
                'nullable',
                'string',
                'max:255',
            ],
        ]);

        $roles = $this->normalizeRoles($validated);

        foreach ($roles as $role) {
            if (!in_array($role, ['supervisor', 'department_head'], true)) {
                throw ValidationException::withMessages([
                    'roles' => ['نقش انتخاب‌شده معتبر نیست.'],
                ]);
            }
        }

        $group = $this->resolveManagedGroup($liaison, $validated);

        $staff = DB::transaction(function () use ($validated, $roles, $group): User {
            $staff = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'password' => $validated['password'],
                'role' => $roles[0],
                'roles' => $roles,
                'academic_group' => $group->name,
                'academic_group_id' => $group->id,
                'is_active' => true,
            ]);

            app(RelationshipLifecycleService::class)->reconcileForUser($staff, [$group->id]);

            return $staff;
        });

        return response()->json([
            'success' => true,
            'message' => 'حساب کارمند آموزشی با موفقیت ایجاد شد.',
            'staff' => $staff->only([
                'id',
                'name',
                'email',
                'role',
                'roles',
                'academic_group',
                'academic_group_id',
                'is_active',
            ]),
        ], 201);
    }

    /**
     * Update supervisor or department head information and roles.
     */
    public function update(Request $request, $id)
    {
        $liaison = $request->user();
        $request->merge([
            'email' => strtolower(trim((string) $request->input('email'))),
        ]);
        $this->ensureIndustryLiaison($liaison);

        $staff = $this->findManagedStaff($liaison, (int) $id);

        $validated = $request->validate([
            'name' => [
                'sometimes',
                'required',
                'string',
                'max:255',
            ],
            'email' => [
                'sometimes',
                'required',
                'email',
                Rule::unique('users', 'email')->ignore($staff->id),
            ],
            'password' => [
                'sometimes',
                'required',
                'string',
                'min:8',
            ],
            'role' => [
                'sometimes',
                'required',
                Rule::in(['supervisor', 'department_head']),
            ],
            'roles' => [
                'sometimes',
                'required',
                'array',
                'min:1',
            ],
            'roles.*' => [
                'required',
                Rule::in(['supervisor', 'department_head']),
                'distinct',
            ],
            'academic_group_id' => [
                'sometimes',
                'required_without:academic_group',
                'nullable',
                'integer',
            ],
            'academic_group' => [
                'sometimes',
                'required_without:academic_group_id',
                'nullable',
                'string',
                'max:255',
            ],
            'is_active' => [
                'sometimes',
                'required',
                'boolean',
            ],
        ]);

        if (
            array_key_exists('academic_group_id', $validated) ||
            array_key_exists('academic_group', $validated)
        ) {
            $group = $this->resolveManagedGroup($liaison, $validated);
            $validated['academic_group'] = $group->name;
            $validated['academic_group_id'] = $group->id;
        }

        $shouldRevokeTokens = !empty($validated['password'])
            || (array_key_exists('is_active', $validated) && !$validated['is_active']);

        if (
            array_key_exists('roles', $validated) ||
            array_key_exists('role', $validated)
        ) {
            $roles = $this->normalizeRoles($validated, $staff);
            $shouldRevokeTokens = $shouldRevokeTokens || $staff->roleNames() !== $roles;

            foreach ($roles as $role) {
                if (!in_array($role, ['supervisor', 'department_head'], true)) {
                    throw ValidationException::withMessages([
                        'roles' => ['نقش انتخاب‌شده معتبر نیست.'],
                    ]);
                }
            }

            $validated['roles'] = $roles;
            $validated['role'] = $roles[0];
        }

        $oldRelatedGroupIds = array_filter([
            $staff->academic_group_id,
            $staff->academic_group,
            $staff->studentProfile()->value('academic_group_id'),
            $staff->studentProfile()->value('academic_group'),
        ]);

        DB::transaction(function () use ($staff, $validated, $shouldRevokeTokens, $oldRelatedGroupIds): void {
            $staff->update($validated);

            if ($staff->studentProfile()->exists()) {
                $staff->studentProfile()->updateOrCreate([], [
                    'academic_group' => $staff->academic_group,
                    'academic_group_id' => $staff->academic_group_id,
                ]);
            }

            if ($shouldRevokeTokens) {
                $staff->tokens()->delete();
            }

            app(RelationshipLifecycleService::class)->reconcileForUser(
                $staff,
                array_values(array_unique([...$oldRelatedGroupIds, $staff->academic_group_id])),
            );
        });

        return response()->json([
            'success' => true,
            'message' => 'اطلاعات کارمند آموزشی با موفقیت ویرایش شد.',
            'staff' => $staff->fresh()->only([
                'id',
                'name',
                'email',
                'role',
                'roles',
                'academic_group',
                'academic_group_id',
                'is_active',
            ]),
        ]);
    }

    /**
     * Activate or deactivate an academic staff account.
     */
    public function updateStatus(Request $request, $id)
    {
        $liaison = $request->user();
        $this->ensureIndustryLiaison($liaison);

        $validated = $request->validate([
            'is_active' => [
                'required',
                'boolean',
            ],
        ]);

        $staff = $this->findManagedStaff($liaison, (int) $id);

        DB::transaction(function () use ($staff, $validated): void {
            $staff->update([
                'is_active' => $validated['is_active'],
            ]);

            if (!$validated['is_active']) {
                $staff->tokens()->delete();
            }

            app(RelationshipLifecycleService::class)->reconcileForUser(
                $staff,
                array_filter([$staff->academic_group_id, $staff->studentProfile()->value('academic_group_id')]),
            );
        });

        return response()->json([
            'success' => true,
            'message' => 'وضعیت حساب با موفقیت به‌روزرسانی شد.',
            'staff' => $staff->fresh()->only([
                'id',
                'name',
                'role',
                'roles',
                'academic_group',
                'academic_group_id',
                'is_active',
            ]),
        ]);
    }
}

<?php
namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\Proposal;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AcademicStaffController extends Controller
{
    /**
     * Get academic groups managed by the authenticated industry liaison.
     */
    private function managedGroupNames(User $liaison)
    {
        return $liaison->managedAcademicGroups()
            ->where('academic_groups.is_active', true)
            ->pluck('academic_groups.name');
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
        $groupNames = $this->managedGroupNames($liaison);

        $staff = User::query()
            ->whereIn('academic_group', $groupNames)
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

        $groupNames = $this->managedGroupNames($liaison);

        $staff = User::query()
            ->whereIn('academic_group', $groupNames)
            ->orderBy('academic_group')
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'email',
                'role',
                'roles',
                'academic_group',
                'is_active',
                'created_at',
            ])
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

                if (
                    !empty($validated['academic_group']) &&
                    $user->academic_group !== $validated['academic_group']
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

        if (!$studentProfile || !$studentProfile->academic_group) {
            return response()->json([
                'success' => false,
                'message' => 'لطفاً ابتدا اطلاعات گروه آموزشی خود را تکمیل کنید.',
            ], 422);
        }

        $supervisors = User::query()
            ->where('is_active', true)
            ->where('academic_group', $studentProfile->academic_group)
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'academic_group',
                'role',
                'roles',
            ])
            ->filter(function ($user) {
                return $user->hasRole('supervisor');
            })
            ->map(function ($user) {
                return $user->only([
                    'id',
                    'name',
                    'academic_group',
                ]);
            })
            ->values();

        return response()->json([
            'success' => true,
            'academic_group' => $studentProfile->academic_group,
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

        $groupNames = $this->managedGroupNames($liaison);

        $proposals = Proposal::with([
            'student:id,name,email',
            'student.studentProfile',
            'supervisor:id,name,email',
            'keywords',
            'approvals.reviewer:id,name,role',
        ])
            ->where('status', 'approved')
            ->whereNotNull('approved_at')
            ->whereHas('student.studentProfile', function ($query) use ($groupNames) {
                $query->whereIn('academic_group', $groupNames);
            })
            ->latest('approved_at')
            ->get();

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

        $staff = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => $validated['password'],
            'role' => $roles[0],
            'roles' => $roles,
            'academic_group' => $group->name,
            'is_active' => true,
        ]);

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
            unset($validated['academic_group_id']);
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

        unset($validated['academic_group_id']);

        $staff->update($validated);

        if ($shouldRevokeTokens) {
            $staff->tokens()->delete();
        }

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

        $staff->update([
            'is_active' => $validated['is_active'],
        ]);

        if (!$validated['is_active']) {
            $staff->tokens()->delete();
        }

        return response()->json([
            'success' => true,
            'message' => 'وضعیت حساب با موفقیت به‌روزرسانی شد.',
            'staff' => $staff->fresh()->only([
                'id',
                'name',
                'role',
                'roles',
                'academic_group',
                'is_active',
            ]),
        ]);
    }
}

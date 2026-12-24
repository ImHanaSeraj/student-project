<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AcademicGroup;
use App\Models\User;
use App\Services\Messaging\RelationshipLifecycleService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AcademicGroupController extends Controller
{
    /**
     * Get all active academic groups.
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $currentStudentGroup = $user?->hasRole('student')
            ? $user->academicGroupName()
            : null;

        $groups = AcademicGroup::query()
            ->where(function ($activeQuery) use ($currentStudentGroup) {
                $activeQuery->where('is_active', true);

                if ($currentStudentGroup) {
                    $activeQuery->orWhere('name', $currentStudentGroup);
                }
            })
            ->orderBy('name')
            ->get([
                'id',
                'name',
                'is_active',
            ]);

        return response()->json([
            'success' => true,
            'groups' => $groups,
        ]);
    }

    /**
     * Create a new academic group.
     */
    public function store(Request $request)
    {
        $liaison = $request->user();

        if (!$liaison->hasRole('industry_liaison')) {
            return response()->json([
                'success' => false,
                'message' => 'فقط مسئول ارتباط با صنعت اجازه افزودن گروه آموزشی را دارد.',
            ], 403);
        }

        // حذف فاصله‌های اضافی ابتدا و انتهای نام
        $request->merge([
            'name' => trim((string) $request->input('name')),
        ]);

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'min:2',
                'max:150',
                Rule::unique('academic_groups', 'name'),
            ],
        ], [
            'name.required' => 'نام گروه آموزشی را وارد کنید.',
            'name.string' => 'نام گروه آموزشی معتبر نیست.',
            'name.min' => 'نام گروه باید حداقل ۲ کاراکتر باشد.',
            'name.max' => 'نام گروه نباید بیشتر از ۱۵۰ کاراکتر باشد.',
            'name.unique' => 'این گروه آموزشی قبلاً ثبت شده است.',
        ]);

        if (AcademicGroup::query()->whereRaw('LOWER(name) = ?', [strtolower($validated['name'])])->exists()) {
            throw ValidationException::withMessages(['name' => ['این گروه آموزشی قبلاً ثبت شده است.']]);
        }

        $group = AcademicGroup::create([
            'name' => $validated['name'],
            'is_active' => true,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'گروه آموزشی با موفقیت اضافه شد.',
            'group' => [
                'id' => $group->id,
                'name' => $group->name,
                'is_active' => $group->is_active,
            ],
        ], 201);
    }

    /**
     * Get academic groups assigned to the authenticated liaison.
     */
    public function managed(Request $request)
    {
        $liaison = $request->user();

        if (!$liaison->hasRole('industry_liaison')) {
            return response()->json([
                'success' => false,
                'message' => 'فقط مسئول ارتباط با صنعت به این بخش دسترسی دارد.',
            ], 403);
        }

        $groups = $liaison->managedAcademicGroups()
            ->where('academic_groups.is_active', true)
            ->orderBy('academic_groups.name')
            ->get([
                'academic_groups.id',
                'academic_groups.name',
                'academic_groups.is_active',
            ]);

        return response()->json([
            'success' => true,
            'total' => $groups->count(),
            'groups' => $groups,
        ]);
    }

    /**
     * Assign multiple academic groups to the authenticated liaison.
     */
    public function updateManaged(Request $request)
    {
        $liaison = $request->user();

        if (!$liaison->hasRole('industry_liaison')) {
            return response()->json([
                'success' => false,
                'message' => 'فقط مسئول ارتباط با صنعت اجازه مدیریت گروه‌ها را دارد.',
            ], 403);
        }

        $validated = $request->validate([
            'group_ids' => [
                'required',
                'array',
            ],
            'group_ids.*' => [
                'required',
                'integer',
                'distinct',
                Rule::exists('academic_groups', 'id'),
            ],
        ]);

        $requestedIds = array_values(array_unique(array_map('intval', $validated['group_ids'])));

        DB::transaction(function () use ($liaison, $requestedIds): void {
            $lockedLiaison = User::query()->whereKey($liaison->id)->lockForUpdate()->firstOrFail();
            $currentlyManagedIds = $lockedLiaison->managedAcademicGroups()
                ->lockForUpdate()
                ->pluck('academic_groups.id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $unauthorizedIds = array_diff($requestedIds, $currentlyManagedIds);

            if ($unauthorizedIds !== []) {
                throw ValidationException::withMessages([
                    'group_ids' => ['مسئول ارتباط با صنعت نمی‌تواند خودش دسترسی به گروه‌های جدید را اعطا کند؛ تخصیص گروه باید توسط مدیر سامانه انجام شود.'],
                ]);
            }

            $inactiveAssignedIds = AcademicGroup::query()
                ->whereIn('id', $currentlyManagedIds)
                ->where('is_active', false)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();
            $syncIds = array_values(array_unique([...$requestedIds, ...$inactiveAssignedIds]));
            $relatedGroupIds = array_values(array_unique([...$currentlyManagedIds, ...$syncIds]));

            $lockedLiaison->managedAcademicGroups()->sync($syncIds);
            app(RelationshipLifecycleService::class)->reconcileForGroups($relatedGroupIds);
        });

        $groups = $liaison->managedAcademicGroups()
            ->where('academic_groups.is_active', true)
            ->orderBy('academic_groups.name')
            ->get([
                'academic_groups.id',
                'academic_groups.name',
                'academic_groups.is_active',
            ]);

        return response()->json([
            'success' => true,
            'message' => 'گروه‌های آموزشی با موفقیت ذخیره شدند.',
            'total' => $groups->count(),
            'groups' => $groups,
        ]);
    }
}

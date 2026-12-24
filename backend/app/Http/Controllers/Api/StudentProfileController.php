<?php
namespace App\Http\Controllers\Api;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use App\Models\AcademicGroup;
use App\Models\StudentProfile;
use App\Services\Messaging\RelationshipLifecycleService;
use App\Support\ActivityLogger;

class StudentProfileController extends Controller
{
    private function ensureStudent(Request $request): void
    {
        if (!$request->user()->hasRole('student')) {
            abort(403, 'فقط دانشجویان می‌توانند به پروفایل تحصیلی دسترسی داشته باشند.');
        }
    }

    public function show(Request $request)
    {
        $this->ensureStudent($request);

        $user = $request->user();
        $profile = StudentProfile::where('user_id', $user->id)->first();

        if (!$profile) {
            $profile = new StudentProfile([
                'academic_group' => $user->academicGroup?->name ?: $user->academic_group,
                'academic_group_id' => $user->academic_group_id,
            ]);
        } elseif ($profile->academicGroup) {
            $profile->academic_group = $profile->academicGroup->name;
        } elseif (!$profile->academic_group && $user->academicGroup) {
            $profile->academic_group = $user->academicGroup->name;
            $profile->academic_group_id = $user->academic_group_id;
        } elseif (!$profile->academic_group && $user->academic_group) {
            $profile->academic_group = $user->academic_group;
        }

        return response()->json([
            'success' => true,
            'profile' => $profile,
            'student' => $user->only(['id', 'name', 'email']),
        ]);
    }

    public function update(Request $request)
    {
        $this->ensureStudent($request);

        $user = $request->user();

        $validated = $request->validate([
            'student_id' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('student_profiles', 'student_id')
                    ->ignore(
                        StudentProfile::where('user_id', $user->id)
                            ->value('id')
                    ),
            ],
            'academic_group' => [
                'required',
                'string',
                'max:255',
                Rule::exists('academic_groups', 'name')->where(function ($query) use ($user) {
                    $currentGroup = $user->academicGroupName();
                    $query->where('is_active', true);

                    if ($currentGroup) {
                        $query->orWhere('name', $currentGroup);
                    }
                }),
            ],
            'semester_of_entry' => ['nullable', 'string', 'max:50'],
            'field_of_study' => ['nullable', 'string', 'max:255'],
            'specialization' => ['nullable', 'string', 'max:255'],
            'degree_level' => ['nullable', Rule::in(['associate', 'bachelor'])],
            'education_system' => ['nullable', Rule::in(['day', 'evening'])],
            'admission_year' => ['nullable', 'integer', 'min:1300', 'max:1500'],
            'completed_credits' => ['nullable', 'integer', 'min:0', 'max:300'],
            'postal_address' => ['nullable', 'string', 'max:2000'],
            'landline' => ['nullable', 'string', 'max:20'],
            'mobile' => ['nullable', 'string', 'max:20'],
        ]);

        $relatedGroupIds = array_filter([
            $user->academic_group_id,
            $user->academic_group,
            $user->studentProfile()->value('academic_group_id'),
            $user->studentProfile()->value('academic_group'),
        ]);

        $profile = DB::transaction(function () use ($user, $validated, $relatedGroupIds) {
            $group = AcademicGroup::query()
                ->where('name', $validated['academic_group'])
                ->firstOrFail();

            $profileData = $validated;
            $profileData['academic_group'] = $group->name;
            $profileData['academic_group_id'] = $group->id;
            $existingProfile = StudentProfile::query()
                ->where('user_id', $user->id)
                ->first();

            $profile = StudentProfile::updateOrCreate(
                ['user_id' => $user->id],
                $profileData
            );

            $userGroupChanged = $user->academic_group !== $group->name
                || (int) $user->academic_group_id !== (int) $group->id;
            $user->academic_group = $group->name;
            $user->academic_group_id = $group->id;
            $user->save();

            $updatedFields = [];
            foreach (array_keys($profileData) as $field) {
                if (! $existingProfile || $existingProfile->getAttribute($field) != $profile->getAttribute($field)) {
                    $updatedFields[] = $field;
                }
            }
            if ($userGroupChanged && ! in_array('academic_group', $updatedFields, true)) {
                $updatedFields[] = 'academic_group';
            }

            app(RelationshipLifecycleService::class)->reconcileForUser($user, $relatedGroupIds);

            if ($updatedFields !== []) {
                ActivityLogger::record(
                    $user,
                    'student.profile.updated',
                    'اطلاعات پروفایل تحصیلی به‌روزرسانی شد.',
                    'student_profile',
                    (int) $profile->id,
                    'پروفایل تحصیلی',
                    ['fields' => $updatedFields],
                );
            }

            return $profile;
        });

        return response()->json([
            'success' => true,
            'message' => 'اطلاعات تحصیلی با موفقیت ذخیره شد.',
            'profile' => $profile,
        ]);
    }
}

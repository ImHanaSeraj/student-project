<?php
namespace Tests\Feature;
use App\Models\AcademicGroup;
use App\Models\Proposal;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AcademicGroupsConsistencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_backfill_preserves_legacy_labels_leaves_missing_groups_unassigned_and_is_repeatable(): void
    {
        $legacyUser = $this->createUser('legacy.mapping@example.test', ['student']);
        $legacyUser->academic_group = ' گروه legacy ';
        $legacyUser->save();
        StudentProfile::create([
            'user_id' => $legacyUser->id,
            'academic_group' => 'گروه پروفایل legacy',
        ]);
        $missingUser = $this->createUser('missing.group@example.test', ['student']);

        $migration = require database_path('migrations/2026_12_20_000000_backfill_canonical_academic_groups.php');
        $migration->up();
        $migration->up();

        $this->assertDatabaseHas('users', [
            'id' => $legacyUser->id,
            'academic_group' => ' گروه legacy ',
        ]);
        $this->assertDatabaseHas('student_profiles', [
            'user_id' => $legacyUser->id,
            'academic_group' => 'گروه پروفایل legacy',
        ]);
        $this->assertDatabaseHas('academic_groups', [
            'name' => ' گروه legacy ',
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $missingUser->id,
            'academic_group' => null,
            'academic_group_id' => null,
        ]);
        $this->assertSame(
            1,
            AcademicGroup::query()->where('name', ' گروه legacy ')->count(),
        );
        $this->assertNotNull(User::findOrFail($legacyUser->id)->academic_group_id);
        $this->assertNotNull(
            StudentProfile::query()->where('user_id', $legacyUser->id)->value('academic_group_id'),
        );

        foreach (['users', 'student_profiles'] as $table) {
            $this->assertTrue(
                collect(DB::select("PRAGMA foreign_key_list('{$table}')"))->contains(
                    fn ($foreignKey) => $foreignKey->table === 'academic_groups'
                        && $foreignKey->from === 'academic_group_id'
                        && $foreignKey->to === 'id',
                ),
                "{$table}.academic_group_id must reference academic_groups.id in SQLite.",
            );
        }
    }

    public function test_legacy_group_three_migration_is_repeatable_and_group_three_is_not_reserved_by_admin(): void
    {
        $mainGroup = AcademicGroup::query()->findOrFail(1);
        $this->assertSame('مهندسی حرفه ای نرم افزار', $mainGroup->name);
        $this->createGroup('گروه آزمایشی شناسه دو');
        $duplicateGroup = AcademicGroup::create([
            'name' => 'گروه تکراری با شناسه سه',
            'is_active' => true,
        ]);
        $this->assertSame(3, $duplicateGroup->id);

        $student = $this->createUser('duplicate.student@example.test', ['student'], $duplicateGroup);
        $student->academic_group = 'متن قدیمی حساب';
        $student->save();
        StudentProfile::create([
            'user_id' => $student->id,
            'academic_group' => 'متن قدیمی پروفایل',
            'academic_group_id' => $duplicateGroup->id,
        ]);
        $liaison = $this->createUser('duplicate.liaison@example.test', ['industry_liaison']);
        $liaison->managedAcademicGroups()->sync([$duplicateGroup->id]);
        $missingGroupUser = $this->createUser('still.unassigned@example.test', ['student']);

        $migration = require database_path('migrations/2026_12_21_000000_canonicalize_duplicate_academic_group_3.php');
        $migration->up();
        $migration->up();

        $this->assertDatabaseHas('academic_groups', [
            'id' => 1,
            'name' => 'مهندسی حرفه ای نرم افزار',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('academic_groups', [
            'id' => 3,
            'name' => 'گروه تکراری با شناسه سه',
            'is_active' => false,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $student->id,
            'academic_group' => 'متن قدیمی حساب',
            'academic_group_id' => 1,
        ]);
        $this->assertDatabaseHas('student_profiles', [
            'user_id' => $student->id,
            'academic_group' => 'متن قدیمی پروفایل',
            'academic_group_id' => 1,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $missingGroupUser->id,
            'academic_group_id' => null,
        ]);
        $this->assertDatabaseHas('users', [
            'id' => $liaison->id,
            'academic_group_id' => null,
        ]);
        $this->assertDatabaseHas('industry_liaison_academic_group', [
            'industry_liaison_id' => $liaison->id,
            'academic_group_id' => 3,
        ]);
        $this->assertDatabaseMissing('industry_liaison_academic_group', [
            'industry_liaison_id' => $liaison->id,
            'academic_group_id' => 1,
        ]);

        Sanctum::actingAs($student);
        $this->getJson('/api/academic-groups')
            ->assertOk()
            ->assertJsonFragment(['id' => 1, 'name' => 'مهندسی حرفه ای نرم افزار'])
            ->assertJsonMissing(['id' => 3]);

        Sanctum::actingAs($liaison);
        $this->getJson('/api/industry-liaison/academic-groups')
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonMissing(['id' => 1])
            ->assertJsonMissing(['id' => 3]);

        $admin = $this->createUser('group.guard.admin@example.test', ['admin'], $mainGroup);
        Sanctum::actingAs($admin);
        $this->putJson('/api/admin/groups/1', [
            'name' => 'مهندسی حرفه ای نرم افزار',
            'is_active' => false,
        ])->assertUnprocessable();
        $this->putJson('/api/admin/groups/3', [
            'name' => 'گروه تکراری با شناسه سه',
            'is_active' => true,
        ])->assertOk();
        $this->deleteJson('/api/admin/groups/3')
            ->assertStatus(409)
            ->assertJsonPath('references.industry_liaison_links', 1);
        $this->assertDatabaseHas('academic_groups', ['id' => 1, 'is_active' => true]);
        $this->assertDatabaseHas('academic_groups', ['id' => 3, 'is_active' => true]);
    }

    public function test_project_seeders_do_not_recreate_deleted_group_three(): void
    {
        $mainGroup = AcademicGroup::query()->findOrFail(1);
        $this->assertSame('مهندسی حرفه ای نرم افزار', $mainGroup->name);
        $graphicsGroup = AcademicGroup::create(['name' => 'گرافیک', 'is_active' => true]);
        $this->assertSame(2, $graphicsGroup->id);
        $this->assertDatabaseMissing('academic_groups', ['id' => 3]);

        config([
            'admin.email' => 'bootstrap-admin@example.test',
            'admin.password' => 'test-only-password',
            'admin.name' => 'Test Admin',
            'admin.academic_group' => $mainGroup->name,
        ]);
        $this->seed(\Database\Seeders\DatabaseSeeder::class);
        $this->seed(\Database\Seeders\DatabaseSeeder::class);

        $this->assertDatabaseHas('academic_groups', [
            'id' => 1,
            'name' => 'مهندسی حرفه ای نرم افزار',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('academic_groups', ['id' => 2, 'name' => 'گرافیک']);
        $this->assertDatabaseMissing('academic_groups', ['id' => 3]);
        $this->assertDatabaseMissing('academic_groups', ['name' => 'حسابداری']);
        $this->assertSame(2, AcademicGroup::query()->count());
    }

    public function test_canonical_catalog_contains_required_group_and_is_publicly_readable(): void
    {
        $this->getJson('/api/academic-groups')
            ->assertOk()
            ->assertJsonFragment([
                'name' => 'مهندسی حرفه ای نرم افزار',
                'is_active' => true,
            ]);
    }

    public function test_registration_assigns_a_canonical_group_to_new_student_accounts(): void
    {
        $group = $this->createGroup('گروه ثبت‌نام');

        $response = $this->postJson('/api/register', [
            'name' => 'New Student',
            'email' => 'new.student@example.test',
            'password' => 'test-only-password',
            'password_confirmation' => 'test-only-password',
            'academic_group' => $group->name,
        ])->assertCreated();

        $this->assertDatabaseHas('users', [
            'id' => $response->json('user.id'),
            'academic_group' => $group->name,
            'academic_group_id' => $group->id,
        ]);
    }

    public function test_student_profile_update_stores_the_same_canonical_group_on_user_and_profile(): void
    {
        $group = $this->createGroup('گروه یک');
        $student = $this->createUser('student@example.test', ['student', 'supervisor']);
        Sanctum::actingAs($student);

        $this->putJson('/api/student-profile', [
            'academic_group' => $group->name,
            'student_id' => 'S-100',
        ])
            ->assertOk()
            ->assertJsonPath('profile.academic_group', $group->name)
            ->assertJsonPath('profile.academic_group_id', $group->id);

        $this->assertDatabaseHas('users', [
            'id' => $student->id,
            'academic_group' => $group->name,
            'academic_group_id' => $group->id,
        ]);
        $this->assertDatabaseHas('student_profiles', [
            'user_id' => $student->id,
            'academic_group' => $group->name,
            'academic_group_id' => $group->id,
        ]);
        $this->assertSame(['student', 'supervisor'], $student->fresh()->roleNames());
    }

    public function test_student_cannot_assign_a_group_outside_the_canonical_catalog(): void
    {
        $student = $this->createUser('student.invalid@example.test', ['student']);
        Sanctum::actingAs($student);

        $this->putJson('/api/student-profile', [
            'academic_group' => 'گروه ساختگی',
        ])->assertUnprocessable();

        $this->assertDatabaseHas('users', [
            'id' => $student->id,
            'academic_group' => null,
            'academic_group_id' => null,
        ]);
    }

    public function test_student_supervisor_options_are_filtered_by_canonical_group_id(): void
    {
        $groupOne = $this->createGroup('گروه یک');
        $groupTwo = $this->createGroup('گروه دو');
        $student = $this->createUser('student.options@example.test', ['student'], $groupOne);
        StudentProfile::create([
            'user_id' => $student->id,
            'academic_group' => $groupOne->name,
            'academic_group_id' => $groupOne->id,
        ]);
        $matchingSupervisor = $this->createUser('supervisor.one@example.test', ['supervisor', 'department_head'], $groupOne);
        $this->createUser('supervisor.two@example.test', ['supervisor'], $groupTwo);
        Sanctum::actingAs($student);

        $this->getJson('/api/available-supervisors')
            ->assertOk()
            ->assertJsonPath('academic_group', $groupOne->name)
            ->assertJsonFragment([
                'id' => $matchingSupervisor->id,
                'academic_group_id' => $groupOne->id,
            ])
            ->assertJsonMissing(['id' => User::query()->where('email', 'supervisor.two@example.test')->value('id')]);
    }

    public function test_department_head_proposals_use_student_profile_group_with_legacy_user_fallback(): void
    {
        $groupOne = $this->createGroup('گروه یک');
        $groupTwo = $this->createGroup('گروه دو');
        $departmentHead = $this->createUser('head@example.test', ['department_head'], $groupOne);
        $profileStudent = $this->createUser('profile.student@example.test', ['student'], $groupOne);
        StudentProfile::create([
            'user_id' => $profileStudent->id,
            'academic_group' => $groupOne->name,
            'academic_group_id' => $groupOne->id,
        ]);
        $legacyStudent = $this->createUser('legacy.student@example.test', ['student'], $groupOne);
        $otherStudent = $this->createUser('other.student@example.test', ['student'], $groupTwo);
        StudentProfile::create([
            'user_id' => $otherStudent->id,
            'academic_group' => $groupTwo->name,
            'academic_group_id' => $groupTwo->id,
        ]);

        $profileProposal = $this->createProposal($profileStudent);
        $legacyProposal = $this->createProposal($legacyStudent);
        $otherProposal = $this->createProposal($otherStudent);
        Sanctum::actingAs($departmentHead);

        $response = $this->getJson('/api/department-head/proposals')->assertOk();
        $proposalIds = collect($response->json('proposals'))->pluck('id')->all();

        $this->assertContains($profileProposal->id, $proposalIds);
        $this->assertContains($legacyProposal->id, $proposalIds);
        $this->assertNotContains($otherProposal->id, $proposalIds);
        $this->assertSame($groupOne->name, $response->json('academic_group'));
    }

    public function test_admin_creation_and_update_assign_one_group_without_losing_multi_role_access(): void
    {
        $groupOne = $this->createGroup('گروه مدیر یک');
        $groupTwo = $this->createGroup('گروه مدیر دو');
        $admin = $this->createUser('account.admin@example.test', ['admin'], $groupOne);
        Sanctum::actingAs($admin);

        $created = $this->postJson('/api/admin/users', [
            'name' => 'Shared Academic Staff',
            'email' => 'multi.role@example.test',
            'password' => 'test-only-password',
            'roles' => ['supervisor', 'department_head'],
            'academic_group' => $groupOne->name,
        ])->assertCreated()
            ->assertJsonPath('user.roles', ['supervisor', 'department_head']);

        $createdId = $created->json('user.id');

        $this->assertDatabaseHas('users', [
            'id' => $createdId,
            'academic_group' => $groupOne->name,
            'academic_group_id' => $groupOne->id,
        ]);

        $this->putJson('/api/admin/users/'.$createdId, [
            'name' => 'Shared Academic Staff',
            'email' => 'multi.role@example.test',
            'roles' => ['supervisor', 'department_head'],
            'academic_group' => $groupTwo->name,
            'is_active' => true,
        ])->assertOk()
            ->assertJsonPath('user.roles', ['supervisor', 'department_head']);

        $updated = User::findOrFail($createdId);
        $this->assertSame(['supervisor', 'department_head'], $updated->roleNames());
        $this->assertTrue($updated->hasRole('supervisor'));
        $this->assertTrue($updated->hasRole('department_head'));
        $this->assertSame($groupTwo->id, $updated->academic_group_id);
    }

    public function test_admin_rejects_industry_liaison_combined_with_either_academic_decision_role(): void
    {
        $group = $this->createGroup('گروه نقش‌های ناسازگار');
        $admin = $this->createUser('role.guard.admin@example.test', ['admin'], $group);
        Sanctum::actingAs($admin);

        foreach (['supervisor', 'department_head'] as $academicRole) {
            $email = "liaison.{$academicRole}@example.test";
            $this->postJson('/api/admin/users', [
                'name' => 'Invalid Liaison Role Combination',
                'email' => $email,
                'password' => 'test-only-password',
                'roles' => ['industry_liaison', $academicRole],
                'academic_group' => $group->name,
                'managed_group_ids' => [$group->id],
            ])->assertUnprocessable()->assertJsonValidationErrors('roles');

            $this->assertDatabaseMissing('users', ['email' => $email]);
        }
    }

    public function test_industry_staff_and_admin_apis_use_the_same_group_records(): void
    {
        $group = $this->createGroup('گروه مشترک');
        $liaison = $this->createUser('liaison@example.test', ['industry_liaison'], $group);
        $liaison->managedAcademicGroups()->sync([$group->id]);
        Sanctum::actingAs($liaison);

        $this->getJson('/api/industry-liaison/academic-groups')
            ->assertOk()
            ->assertJsonFragment(['id' => $group->id, 'name' => $group->name]);

        $staffResponse = $this->postJson('/api/academic-staff', [
            'name' => 'Test Supervisor',
            'email' => 'new.staff@example.test',
            'password' => 'test-only-password',
            'roles' => ['supervisor', 'department_head'],
            'academic_group_id' => $group->id,
        ])->assertCreated();

        $staffId = $staffResponse->json('staff.id');
        $this->assertDatabaseHas('users', [
            'id' => $staffId,
            'academic_group' => $group->name,
            'academic_group_id' => $group->id,
        ]);
        $this->assertSame(
            ['supervisor', 'department_head'],
            User::findOrFail($staffId)->roleNames(),
        );

        $admin = $this->createUser('admin@example.test', ['admin'], $group);
        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/groups')
            ->assertOk()
            ->assertJsonFragment(['id' => $group->id, 'name' => $group->name]);
    }

    private function createGroup(string $name): AcademicGroup
    {
        return AcademicGroup::query()->firstOrCreate(
            ['name' => $name],
            ['is_active' => true],
        );
    }

    private function createUser(string $email, array $roles, ?AcademicGroup $group = null): User
    {
        return User::create([
            'name' => 'Test User',
            'email' => $email,
            'password' => Hash::make('test-only-password'),
            'role' => $roles[0],
            'roles' => $roles,
            'academic_group' => $group?->name,
            'academic_group_id' => $group?->id,
            'is_active' => true,
        ]);
    }

    private function createProposal(User $student): Proposal
    {
        return Proposal::create([
            'student_id' => $student->id,
            'title' => 'Test proposal',
            'project_description' => 'Test project description',
            'methodology' => 'Test methodology',
            'status' => 'supervisor_approved',
        ]);
    }
}

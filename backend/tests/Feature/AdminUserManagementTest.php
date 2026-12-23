<?php

namespace Tests\Feature;

use App\Models\AcademicGroup;
use App\Models\ActivityLog;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminUserManagementTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.email' => 'protected.root@example.test']);
    }

    public function test_admin_creates_liaison_with_explicit_managed_groups_and_rejects_academic_role_combination(): void
    {
        $main = AcademicGroup::query()->findOrFail(1);
        $first = AcademicGroup::create(['name' => 'Liaison group one', 'is_active' => true]);
        $second = AcademicGroup::create(['name' => 'Liaison group two', 'is_active' => true]);
        $admin = $this->user('management.admin@example.test', ['admin'], $main);
        Sanctum::actingAs($admin);

        $created = $this->postJson('/api/admin/users', [
            'name' => 'Administrative Liaison',
            'email' => 'liaison.created@example.test',
            'password' => 'test-password-only',
            'roles' => ['industry_liaison'],
            'academic_group' => null,
            'managed_group_ids' => [$first->id, $second->id],
            'is_active' => true,
        ])->assertCreated()
            ->assertJsonPath('user.roles', ['industry_liaison'])
            ->assertJsonPath('user.academic_group_id', null)
            ->assertJsonPath('user.managed_group_ids', [$first->id, $second->id])
            ->assertJsonMissingPath('user.password')
            ->assertJsonMissingPath('user.remember_token');

        $liaisonId = $created->json('user.id');
        $this->assertDatabaseHas('industry_liaison_academic_group', [
            'industry_liaison_id' => $liaisonId,
            'academic_group_id' => $first->id,
        ]);
        $this->assertDatabaseHas('industry_liaison_academic_group', [
            'industry_liaison_id' => $liaisonId,
            'academic_group_id' => $second->id,
        ]);

        $this->postJson('/api/admin/users', [
            'name' => 'Invalid Combined Account',
            'email' => 'liaison.supervisor@example.test',
            'password' => 'test-password-only',
            'roles' => ['industry_liaison', 'supervisor'],
            'academic_group' => $first->name,
            'managed_group_ids' => [$first->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('roles');
    }

    public function test_liaison_cannot_grant_itself_access_to_a_new_group(): void
    {
        $main = AcademicGroup::query()->findOrFail(1);
        $assigned = AcademicGroup::create(['name' => 'Admin-assigned liaison group', 'is_active' => true]);
        $unassigned = AcademicGroup::create(['name' => 'Unassigned liaison group', 'is_active' => true]);
        $liaison = $this->user('self-scope.liaison@example.test', ['industry_liaison'], null);
        $liaison->managedAcademicGroups()->sync([$assigned->id]);
        Sanctum::actingAs($liaison);

        $this->putJson('/api/industry-liaison/academic-groups', [
            'group_ids' => [$unassigned->id],
        ])->assertUnprocessable()->assertJsonValidationErrors('group_ids');

        $this->assertDatabaseHas('industry_liaison_academic_group', [
            'industry_liaison_id' => $liaison->id,
            'academic_group_id' => $assigned->id,
        ]);
        $this->assertDatabaseMissing('industry_liaison_academic_group', [
            'industry_liaison_id' => $liaison->id,
            'academic_group_id' => $unassigned->id,
        ]);
        $this->assertDatabaseHas('academic_groups', ['id' => $main->id]);
    }

    public function test_account_update_audit_records_changed_field_names_without_private_values_and_logs_password_only_changes(): void
    {
        $group = AcademicGroup::query()->findOrFail(1);
        $admin = $this->user('audit.admin@example.test', ['admin'], $group);
        $staff = $this->user('private.staff@example.test', ['supervisor'], $group);
        Sanctum::actingAs($admin);

        $this->putJson('/api/admin/users/'.$staff->id, [
            'name' => 'Updated Confidential Staff Name',
            'email' => 'updated.private.staff@example.test',
            'roles' => ['supervisor'],
            'academic_group' => $group->name,
            'is_active' => true,
            'password' => 'Audit-Changed-Password-51!',
        ])->assertOk();

        $audit = ActivityLog::query()->where('action', 'user.updated')->firstOrFail();
        $this->assertSame(['name', 'email', 'password'], $audit->metadata['fields']);
        foreach ([
            'private.staff@example.test',
            'updated.private.staff@example.test',
            'Management Test User',
            'Updated Confidential Staff Name',
            'Audit-Changed-Password-51!',
        ] as $privateValue) {
            $this->assertStringNotContainsString($privateValue, $audit->toJson());
        }

        $this->putJson('/api/admin/users/'.$staff->id, [
            'name' => 'Updated Confidential Staff Name',
            'email' => 'updated.private.staff@example.test',
            'roles' => ['supervisor'],
            'academic_group' => $group->name,
            'is_active' => true,
            'password' => 'Audit-Password-Only-62!',
        ])->assertOk();

        $passwordAudit = ActivityLog::query()->where('action', 'user.updated')->latest('id')->firstOrFail();
        $this->assertSame(['password'], $passwordAudit->metadata['fields']);
        $this->assertStringNotContainsString('Audit-Password-Only-62!', $passwordAudit->toJson());
        $this->assertDatabaseCount('activity_logs', 2);
    }

    public function test_admin_can_preserve_the_shared_supervisor_and_department_head_account_and_group(): void
    {
        $group = AcademicGroup::query()->findOrFail(1);
        $admin = $this->user('shared-role.admin@example.test', ['admin'], $group);
        $staff = $this->user('shared.role.staff@example.test', ['supervisor'], $group);
        Sanctum::actingAs($admin);

        $this->putJson('/api/admin/users/'.$staff->id, [
            'name' => $staff->name,
            'email' => $staff->email,
            'roles' => ['supervisor', 'department_head'],
            'academic_group' => $group->name,
            'managed_group_ids' => [],
            'is_active' => true,
        ])->assertOk()
            ->assertJsonPath('user.roles', ['supervisor', 'department_head'])
            ->assertJsonPath('user.academic_group_id', $group->id);

        $this->assertSame(['supervisor', 'department_head'], $staff->fresh()->roleNames());
        $this->assertDatabaseHas('users', [
            'id' => $staff->id,
            'role' => 'supervisor',
            'academic_group_id' => $group->id,
        ]);
    }

    public function test_liaison_group_changes_keep_administrative_history_and_deactivation_never_erases_it(): void
    {
        $main = AcademicGroup::query()->findOrFail(1);
        $first = AcademicGroup::create(['name' => 'Former liaison scope', 'is_active' => true]);
        $second = AcademicGroup::create(['name' => 'Current liaison scope', 'is_active' => true]);
        $admin = $this->user('liaison-history.admin@example.test', ['admin'], $main);
        $liaison = $this->user('history.liaison@example.test', ['industry_liaison'], null);
        $liaison->managedAcademicGroups()->sync([$first->id]);
        $student = $this->user('history.student@example.test', ['student'], $main);
        $proposal = Proposal::create([
            'student_id' => $student->id,
            'academic_group_id' => $main->id,
            'title' => 'History retention proposal',
            'project_description' => 'A proposal with administrative history.',
            'methodology' => 'A valid test methodology.',
            'status' => 'approved',
            'approved_at' => now(),
        ]);
        DB::table('proposal_industry_events')->insert([
            'proposal_id' => $proposal->id,
            'actor_id' => $liaison->id,
            'actor_name' => $liaison->name,
            'actor_role' => 'industry_liaison',
            'event_type' => 'follow_up',
            'title' => 'Original administrative event',
            'occurred_at' => now(),
            'created_at' => now(),
        ]);
        Sanctum::actingAs($admin);

        $this->putJson('/api/admin/users/'.$liaison->id, [
            'name' => $liaison->name,
            'email' => $liaison->email,
            'roles' => ['industry_liaison'],
            'academic_group' => null,
            'managed_group_ids' => [$second->id],
            'is_active' => false,
        ])->assertOk()->assertJsonPath('user.managed_group_ids', [$second->id]);

        $this->assertDatabaseMissing('industry_liaison_academic_group', [
            'industry_liaison_id' => $liaison->id,
            'academic_group_id' => $first->id,
        ]);
        $this->assertDatabaseHas('industry_liaison_academic_group', [
            'industry_liaison_id' => $liaison->id,
            'academic_group_id' => $second->id,
        ]);
        $this->assertDatabaseHas('proposal_industry_events', [
            'proposal_id' => $proposal->id,
            'actor_id' => $liaison->id,
            'actor_name' => $liaison->name,
        ]);

        $this->deleteJson('/api/admin/users/'.$liaison->id)
            ->assertOk()
            ->assertJsonPath('mode', 'deactivated')
            ->assertJsonPath('dependencies.administrative_events', 1);
        $this->assertDatabaseHas('users', ['id' => $liaison->id, 'is_active' => false]);
        $this->assertDatabaseHas('proposal_industry_events', [
            'proposal_id' => $proposal->id,
            'actor_id' => $liaison->id,
            'actor_name' => $liaison->name,
        ]);
    }

    public function test_primary_admin_cannot_be_edited_and_duplicate_email_or_unassigned_academic_role_is_rejected(): void
    {
        $group = AcademicGroup::query()->findOrFail(1);
        $admin = $this->user('primary-guard.admin@example.test', ['admin'], $group);
        $primary = $this->user('protected.root@example.test', ['admin'], $group);
        $originalPassword = $primary->password;
        Sanctum::actingAs($admin);

        $this->putJson('/api/admin/users/'.$primary->id, [
            'name' => 'Attempted primary edit',
            'email' => 'protected.root@example.test',
            'roles' => ['student'],
            'academic_group' => $group->name,
            'is_active' => false,
            'password' => 'different-test-password',
        ])->assertUnprocessable();
        $this->assertSame('Primary Admin', $primary->fresh()->name);
        $this->assertSame($originalPassword, $primary->fresh()->password);

        User::create([
            'name' => 'Legacy Email Case',
            'email' => 'CASE.DUPLICATE@example.test',
            'password' => 'test-password-only',
            'role' => 'admin',
            'roles' => ['admin'],
            'is_active' => true,
        ]);
        $this->postJson('/api/admin/users', [
            'name' => 'Duplicate Email',
            'email' => 'case.duplicate@example.test',
            'password' => 'test-password-only',
            'roles' => ['admin'],
            'academic_group' => null,
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        $this->postJson('/api/admin/users', [
            'name' => 'Unassigned Supervisor',
            'email' => 'no.group.supervisor@example.test',
            'password' => 'test-password-only',
            'roles' => ['supervisor'],
            'academic_group' => null,
        ])->assertUnprocessable()->assertJsonValidationErrors('academic_group');
    }

    public function test_group_names_are_trimmed_and_duplicate_names_are_rejected(): void
    {
        $group = AcademicGroup::create(['name' => 'Duplicate group', 'is_active' => true]);
        $admin = $this->user('group-name.admin@example.test', ['admin'], AcademicGroup::query()->findOrFail(1));
        Sanctum::actingAs($admin);

        $this->postJson('/api/admin/groups', ['name' => '  duplicate group  '])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('name');
        $this->assertSame(1, AcademicGroup::query()->where('name', 'Duplicate group')->count());
        $this->assertDatabaseHas('academic_groups', ['id' => $group->id, 'name' => 'Duplicate group']);
    }

    private function user(string $email, array $roles, ?AcademicGroup $group): User
    {
        return User::create([
            'name' => $email === 'protected.root@example.test' ? 'Primary Admin' : 'Management Test User',
            'email' => $email,
            'password' => Hash::make('test-password-only'),
            'role' => $roles[0],
            'roles' => $roles,
            'academic_group' => $group?->name,
            'academic_group_id' => $group?->id,
            'is_active' => true,
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\AcademicGroup;
use App\Models\ActivityLog;
use App\Models\Proposal;
use App\Models\ProposalApproval;
use App\Models\ProposalFile;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminDeletionSafetyTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['admin.email' => 'protected.root@example.test']);
    }

    public function test_admin_can_physically_delete_a_user_without_history_and_audit_it(): void
    {
        $group = $this->mainGroup();
        $admin = $this->makeUser('ops.admin@example.test', ['admin'], $group);
        $target = $this->makeUser('new.user@example.test', ['student'], $group);
        Sanctum::actingAs($admin);

        $this->deleteJson('/api/admin/users/'.$target->id)
            ->assertOk()
            ->assertJsonPath('mode', 'deleted');

        $this->assertDatabaseMissing('users', ['id' => $target->id]);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'user.deleted',
            'target_type' => 'user',
            'target_id' => $target->id,
        ]);
    }

    public function test_user_with_profile_proposals_reviews_files_and_audit_history_is_deactivated_without_losing_records(): void
    {
        $group = $this->mainGroup();
        $admin = $this->makeUser('ops.history-admin@example.test', ['admin'], $group);
        $target = $this->makeUser('history.user@example.test', ['student', 'supervisor'], $group);
        StudentProfile::create([
            'user_id' => $target->id,
            'academic_group' => $group->name,
            'academic_group_id' => $group->id,
            'student_id' => 'HISTORY-1',
        ]);
        $proposal = Proposal::create([
            'student_id' => $target->id,
            'supervisor_id' => $target->id,
            'academic_group_id' => $group->id,
            'title' => 'Preserve this proposal',
            'project_description' => 'A historical project description.',
            'methodology' => 'A historical method.',
            'status' => 'approved',
        ]);
        $approval = ProposalApproval::create([
            'proposal_id' => $proposal->id,
            'reviewer_id' => $target->id,
            'stage' => 'supervisor',
            'decision' => 'approved',
            'comments' => 'Historical review must remain.',
        ]);
        $file = ProposalFile::create([
            'proposal_id' => $proposal->id,
            'uploaded_by' => $target->id,
            'original_name' => 'evidence.pdf',
            'stored_name' => 'stored-evidence.pdf',
            'file_path' => 'proposals/stored-evidence.pdf',
            'file_type' => 'attachment',
            'file_size' => 100,
        ]);
        ActivityLog::create([
            'actor_id' => $target->id,
            'action' => 'test.historical',
            'description' => 'Historical actor entry.',
            'target_type' => 'proposal',
            'target_id' => $proposal->id,
            'target_label' => $proposal->title,
        ]);
        Sanctum::actingAs($admin);

        $this->deleteJson('/api/admin/users/'.$target->id)
            ->assertOk()
            ->assertJsonPath('mode', 'deactivated')
            ->assertJsonPath('dependencies.submitted_proposals', 1)
            ->assertJsonPath('dependencies.supervised_proposals', 1)
            ->assertJsonPath('dependencies.review_records', 1)
            ->assertJsonPath('dependencies.uploaded_files', 1);

        $this->assertDatabaseHas('users', ['id' => $target->id, 'is_active' => false]);
        $this->assertDatabaseHas('student_profiles', ['user_id' => $target->id, 'student_id' => 'HISTORY-1']);
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id, 'status' => 'approved']);
        $this->assertDatabaseHas('proposal_approvals', ['id' => $approval->id, 'comments' => 'Historical review must remain.']);
        $this->assertDatabaseHas('proposal_files', ['id' => $file->id, 'file_path' => 'proposals/stored-evidence.pdf']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'test.historical', 'actor_id' => $target->id]);
    }

    public function test_configured_primary_admin_and_current_admin_account_cannot_be_deleted(): void
    {
        $group = $this->mainGroup();
        $admin = $this->makeUser('ops.protector@example.test', ['admin'], $group);
        $primary = $this->makeUser('protected.root@example.test', ['admin'], $group);
        Sanctum::actingAs($admin);

        $this->deleteJson('/api/admin/users/'.$primary->id)->assertUnprocessable();
        $this->assertDatabaseHas('users', ['id' => $primary->id, 'is_active' => true]);

        $this->deleteJson('/api/admin/users/'.$admin->id)->assertUnprocessable();
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'is_active' => true]);
    }

    public function test_non_admin_cannot_delete_accounts_or_groups(): void
    {
        $group = $this->mainGroup();
        $student = $this->makeUser('ordinary.student@example.test', ['student'], $group);
        $target = $this->makeUser('ordinary.target@example.test', ['student'], $group);
        $otherGroup = AcademicGroup::create(['name' => 'گروه بدون وابستگی', 'is_active' => true]);
        Sanctum::actingAs($student);

        $this->deleteJson('/api/admin/users/'.$target->id)->assertForbidden();
        $this->deleteJson('/api/admin/groups/'.$otherGroup->id)->assertForbidden();
        $this->assertDatabaseHas('users', ['id' => $target->id]);
        $this->assertDatabaseHas('academic_groups', ['id' => $otherGroup->id]);
    }

    public function test_unreferenced_group_can_be_edited_toggled_and_deleted(): void
    {
        $group = $this->mainGroup();
        $admin = $this->makeUser('group.ops@example.test', ['admin'], $group);
        $target = AcademicGroup::create(['name' => 'گروه قابل مدیریت', 'is_active' => true]);
        Sanctum::actingAs($admin);

        $this->putJson('/api/admin/groups/'.$target->id, [
            'name' => 'گروه ویرایش‌شده',
            'is_active' => false,
        ])->assertOk();
        $this->putJson('/api/admin/groups/'.$target->id, [
            'name' => 'گروه ویرایش‌شده',
            'is_active' => true,
        ])->assertOk();
        $this->deleteJson('/api/admin/groups/'.$target->id)->assertOk();

        $this->assertDatabaseMissing('academic_groups', ['id' => $target->id]);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'group.deleted',
            'target_type' => 'academic_group',
            'target_id' => $target->id,
        ]);
    }

    public function test_group_with_account_profile_proposal_or_liaison_links_is_not_deleted(): void
    {
        $main = $this->mainGroup();
        $group = AcademicGroup::create(['name' => 'گروه دارای وابستگی', 'is_active' => true]);
        $student = $this->makeUser('dependent.student@example.test', ['student'], $group);
        StudentProfile::create([
            'user_id' => $student->id,
            'academic_group' => $group->name,
            'academic_group_id' => $group->id,
        ]);
        $proposal = Proposal::create([
            'student_id' => $student->id,
            'academic_group_id' => $group->id,
            'title' => 'Dependent proposal',
            'project_description' => 'Keep this proposal.',
            'methodology' => 'Preserve this method.',
        ]);
        $liaison = $this->makeUser('dependent.liaison@example.test', ['industry_liaison'], $main);
        $liaison->managedAcademicGroups()->sync([$group->id]);
        $admin = $this->makeUser('group.dependency-admin@example.test', ['admin'], $main);
        Sanctum::actingAs($admin);

        $this->deleteJson('/api/admin/groups/'.$group->id)
            ->assertStatus(409)
            ->assertJsonPath('references.user_group_ids', 1)
            ->assertJsonPath('references.profile_group_ids', 1)
            ->assertJsonPath('references.proposals', 1)
            ->assertJsonPath('references.industry_liaison_links', 1);

        $this->assertDatabaseHas('academic_groups', ['id' => $group->id]);
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id, 'academic_group_id' => $group->id]);
        $this->assertDatabaseHas('industry_liaison_academic_group', [
            'industry_liaison_id' => $liaison->id,
            'academic_group_id' => $group->id,
        ]);
    }

    private function mainGroup(): AcademicGroup
    {
        return AcademicGroup::query()->whereKey(1)->firstOrFail();
    }

    private function makeUser(string $email, array $roles, AcademicGroup $group): User
    {
        return User::create([
            'name' => 'Test Account',
            'email' => $email,
            'password' => Hash::make('test-only-password'),
            'role' => $roles[0],
            'roles' => $roles,
            'academic_group' => $group->name,
            'academic_group_id' => $group->id,
            'is_active' => true,
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\AcademicGroup;
use App\Models\ActivityLog;
use App\Models\Proposal;
use App\Models\ProposalIndustryEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminProposalResetTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_reset_removes_proposals_and_dependent_review_data_but_preserves_accounts_groups_and_audit_logs(): void
    {
        Storage::fake('local');
        $group = AcademicGroup::create(['name' => 'Admin reset preservation group', 'is_active' => true]);
        $admin = $this->createUser('proposal.reset.admin@example.test', 'admin');
        $student = $this->createUser('proposal.reset.student@example.test', 'student', $group);
        $supervisor = $this->createUser('proposal.reset.supervisor@example.test', 'supervisor', $group);
        $departmentHead = $this->createUser('proposal.reset.head@example.test', 'department_head', $group);
        $proposal = $this->createProposal($student, $supervisor, 'approved');
        $keyword = $proposal->keywords()->create(['keyword' => 'reset keyword']);
        $supervisorApproval = $proposal->approvals()->create([
            'reviewer_id' => $supervisor->id,
            'stage' => 'supervisor',
            'decision' => 'approved',
            'reviewed_at' => now(),
        ]);
        $headApproval = $proposal->approvals()->create([
            'reviewer_id' => $departmentHead->id,
            'stage' => 'department_head',
            'decision' => 'approved',
            'comments' => 'Review record for reset test',
            'reviewed_at' => now(),
        ]);
        Storage::disk('local')->put('proposals/reset-test.pdf', 'real proposal file bytes');
        $file = $proposal->files()->create([
            'uploaded_by' => $student->id,
            'original_name' => 'reset-test.pdf',
            'stored_name' => 'reset-test.pdf',
            'file_path' => 'proposals/reset-test.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 24,
            'file_type' => 'proposal_document',
        ]);
        $historicalLog = ActivityLog::create([
            'actor_id' => $supervisor->id,
            'action' => 'proposal.approved',
            'description' => 'Historical approval audit event',
            'target_type' => 'proposal',
            'target_id' => $proposal->id,
            'target_label' => $proposal->title,
        ]);

        Sanctum::actingAs($admin);
        $this->postJson('/api/admin/reset/proposals', [
            'confirmation' => 'RESET NON-REJECTED PROPOSALS',
        ])->assertOk()
            ->assertJsonPath('deleted.proposals', 1)
            ->assertJsonPath('deleted.approvals', 2)
            ->assertJsonPath('deleted.keywords', 1)
            ->assertJsonPath('deleted.files', 1)
            ->assertJsonPath('deleted.proposal_activity_logs', 1)
            ->assertJsonPath('file_cleanup_pending', 0);

        $this->assertDatabaseMissing('proposals', ['id' => $proposal->id]);
        $this->assertDatabaseMissing('proposal_approvals', ['id' => $supervisorApproval->id]);
        $this->assertDatabaseMissing('proposal_approvals', ['id' => $headApproval->id]);
        $this->assertDatabaseMissing('proposal_keywords', ['id' => $keyword->id]);
        $this->assertDatabaseMissing('proposal_files', ['id' => $file->id]);
        Storage::disk('local')->assertMissing('proposals/reset-test.pdf');
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'role' => 'admin']);
        $this->assertDatabaseHas('users', ['id' => $student->id, 'role' => 'student']);
        $this->assertDatabaseHas('academic_groups', ['id' => $group->id]);
        $this->assertDatabaseMissing('activity_logs', ['id' => $historicalLog->id]);
        $this->assertDatabaseHas('activity_logs', [
            'actor_id' => $admin->id,
            'action' => 'admin.proposals.reset',
        ]);
    }

    public function test_admin_reset_preserves_final_rejected_proposal_and_its_entire_review_history_and_files(): void
    {
        Storage::fake('local');
        $group = AcademicGroup::create(['name' => 'Admin reset final rejection group', 'is_active' => true]);
        $admin = $this->createUser('proposal.reset.final-admin@example.test', 'admin');
        $student = $this->createUser('proposal.reset.final-student@example.test', 'student', $group);
        $supervisor = $this->createUser('proposal.reset.final-supervisor@example.test', 'supervisor', $group);
        $proposal = $this->createProposal($student, $supervisor, 'rejected');
        $review = $proposal->approvals()->create([
            'reviewer_id' => $supervisor->id,
            'stage' => 'supervisor',
            'decision' => 'rejected',
            'comments' => 'Final decision: do not erase this history.',
            'reviewed_at' => now(),
        ]);
        Storage::disk('local')->put('proposals/final-rejection.pdf', 'preserved evidence');
        $file = $proposal->files()->create([
            'uploaded_by' => $student->id,
            'original_name' => 'final-rejection.pdf',
            'stored_name' => 'final-rejection.pdf',
            'file_path' => 'proposals/final-rejection.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 18,
            'file_type' => 'attachment',
        ]);
        $audit = ActivityLog::create([
            'actor_id' => $supervisor->id,
            'action' => 'proposal.reviewed.supervisor',
            'description' => 'Final rejection event',
            'target_type' => 'proposal',
            'target_id' => $proposal->id,
            'target_label' => $proposal->title,
        ]);

        Sanctum::actingAs($admin);
        $this->postJson('/api/admin/reset/proposals', [
            'confirmation' => 'RESET NON-REJECTED PROPOSALS',
        ])->assertOk()
            ->assertJsonPath('deleted.proposals', 0)
            ->assertJsonPath('deleted.preserved_final_rejections', 1)
            ->assertJsonPath('deleted.approvals', 0)
            ->assertJsonPath('deleted.files', 0);

        $this->assertDatabaseHas('proposals', ['id' => $proposal->id, 'status' => 'rejected']);
        $this->assertDatabaseHas('proposal_approvals', [
            'id' => $review->id,
            'decision' => 'rejected',
            'comments' => 'Final decision: do not erase this history.',
        ]);
        $this->assertDatabaseHas('proposal_files', ['id' => $file->id, 'proposal_id' => $proposal->id]);
        $this->assertDatabaseHas('activity_logs', ['id' => $audit->id, 'target_id' => $proposal->id]);
        Storage::disk('local')->assertExists('proposals/final-rejection.pdf');
    }

    public function test_only_admin_with_exact_confirmation_can_reset_proposals(): void
    {
        $group = AcademicGroup::create(['name' => 'Admin reset authorization group', 'is_active' => true]);
        $admin = $this->createUser('proposal.reset.auth-admin@example.test', 'admin');
        $student = $this->createUser('proposal.reset.auth-student@example.test', 'student', $group);
        $supervisor = $this->createUser('proposal.reset.auth-supervisor@example.test', 'supervisor', $group);
        $proposal = $this->createProposal($student, $supervisor, 'approved');

        Sanctum::actingAs($admin);
        $this->postJson('/api/admin/reset/proposals', ['confirmation' => 'DELETE PROPOSALS'])
            ->assertUnprocessable();
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id]);

        Sanctum::actingAs($student);
        $this->postJson('/api/admin/reset/proposals', [
            'confirmation' => 'RESET NON-REJECTED PROPOSALS',
        ])->assertForbidden();
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id]);
    }

    public function test_admin_reset_preserves_any_proposal_with_permanent_liaison_history(): void
    {
        $group = AcademicGroup::create(['name' => 'Admin reset liaison preservation group', 'is_active' => true]);
        $admin = $this->createUser('proposal.reset.liaison-admin@example.test', 'admin');
        $student = $this->createUser('proposal.reset.liaison-student@example.test', 'student', $group);
        $supervisor = $this->createUser('proposal.reset.liaison-supervisor@example.test', 'supervisor', $group);
        $proposal = $this->createProposal($student, $supervisor, 'approved');
        $event = ProposalIndustryEvent::create([
            'proposal_id' => $proposal->id,
            'actor_id' => 99999,
            'actor_name' => 'Historical industry liaison',
            'actor_role' => 'industry_liaison',
            'event_type' => 'referral',
            'title' => 'Permanent referral',
            'occurred_at' => now(),
            'administrative_status' => 'referred',
        ]);

        Sanctum::actingAs($admin);
        $this->postJson('/api/admin/reset/proposals', [
            'confirmation' => 'RESET NON-REJECTED PROPOSALS',
        ])->assertOk()
            ->assertJsonPath('deleted.proposals', 0)
            ->assertJsonPath('deleted.preserved_liaison_history', 1);

        $this->assertDatabaseHas('proposals', ['id' => $proposal->id]);
        $this->assertDatabaseHas('proposal_industry_events', [
            'id' => $event->id,
            'actor_name' => 'Historical industry liaison',
            'event_type' => 'referral',
        ]);
    }

    public function test_database_rollback_keeps_proposals_and_files_if_reset_audit_record_fails(): void
    {
        Storage::fake('local');
        $group = AcademicGroup::create(['name' => 'Admin reset rollback group', 'is_active' => true]);
        $admin = $this->createUser('proposal.reset.rollback-admin@example.test', 'admin');
        $student = $this->createUser('proposal.reset.rollback-student@example.test', 'student', $group);
        $supervisor = $this->createUser('proposal.reset.rollback-supervisor@example.test', 'supervisor', $group);
        $proposal = $this->createProposal($student, $supervisor, 'draft');
        Storage::disk('local')->put('proposals/rollback.pdf', 'must remain after transaction rollback');
        $proposal->files()->create([
            'uploaded_by' => $student->id,
            'original_name' => 'rollback.pdf',
            'stored_name' => 'rollback.pdf',
            'file_path' => 'proposals/rollback.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 35,
            'file_type' => 'proposal_document',
        ]);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER fail_admin_proposal_reset_audit
            BEFORE INSERT ON activity_logs
            WHEN NEW.action = 'admin.proposals.reset'
            BEGIN
                SELECT RAISE(ABORT, 'audit insert failure');
            END;
            SQL);
        Sanctum::actingAs($admin);

        $this->withoutExceptionHandling();
        $failure = null;
        try {
            $this->postJson('/api/admin/reset/proposals', [
                'confirmation' => 'RESET NON-REJECTED PROPOSALS',
            ]);
        } catch (\Throwable $exception) {
            $failure = $exception;
        }

        $this->assertNotNull($failure, 'The injected audit failure must abort the reset request.');
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id]);
        $this->assertDatabaseHas('proposal_files', ['proposal_id' => $proposal->id]);
        Storage::disk('local')->assertExists('proposals/rollback.pdf');
    }

    private function createUser(string $email, string $role, ?AcademicGroup $group = null): User
    {
        return User::create([
            'name' => 'Reset Feature Test User',
            'email' => $email,
            'password' => Hash::make('test-only-password'),
            'role' => $role,
            'roles' => [$role],
            'academic_group_id' => $group?->id,
            'academic_group' => $group?->name,
            'is_active' => true,
        ]);
    }

    private function createProposal(User $student, User $supervisor, string $status): Proposal
    {
        return Proposal::create([
            'student_id' => $student->id,
            'supervisor_id' => $supervisor->id,
            'title' => 'Proposal to be reset',
            'project_description' => 'A real proposal body used to verify cascading deletion.',
            'methodology' => 'A documented test methodology.',
            'status' => $status,
            'submitted_at' => now(),
            'approved_at' => $status === 'approved' ? now() : null,
        ]);
    }
}

<?php

namespace Tests\Feature;

use App\Models\AcademicGroup;
use App\Models\Proposal;
use App\Models\ProposalApproval;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RejectedProposalFinalityTest extends TestCase
{
    use RefreshDatabase;

    public function test_student_cannot_edit_a_finally_rejected_proposal(): void
    {
        $group = $this->group();
        $student = $this->student('final.student@example.test', $group);
        $supervisor = $this->user('final.supervisor@example.test', ['supervisor'], $group);
        $proposal = $this->proposal($student, $supervisor, 'rejected');
        $approval = $proposal->approvals()->create([
            'reviewer_id' => $supervisor->id,
            'stage' => 'supervisor',
            'decision' => 'rejected',
            'comments' => 'This rejection is final and must remain in the audit history.',
            'reviewed_at' => now(),
        ]);
        Sanctum::actingAs($student);

        $this->putJson('/api/proposals/'.$proposal->id, $this->validProposalPayload([
            'title' => 'Attempted overwrite',
        ]))->assertConflict();

        $this->assertDatabaseHas('proposals', [
            'id' => $proposal->id,
            'status' => 'rejected',
            'title' => 'Original title',
        ]);
        $this->assertDatabaseHas('proposal_approvals', [
            'id' => $approval->id,
            'decision' => 'rejected',
            'comments' => 'This rejection is final and must remain in the audit history.',
        ]);
        $this->assertDatabaseCount('proposal_approvals', 1);
        $this->getJson('/api/proposals')->assertOk()->assertJsonFragment([
            'id' => $proposal->id,
            'status' => 'rejected',
        ]);
        $this->getJson('/api/proposals/'.$proposal->id)->assertOk()
            ->assertJsonFragment(['comments' => 'This rejection is final and must remain in the audit history.']);
        $this->deleteJson('/api/proposals/'.$proposal->id)->assertConflict();
    }

    public function test_direct_api_status_changes_cannot_reopen_a_rejected_proposal_or_rewrite_its_decision(): void
    {
        $group = $this->group();
        $student = $this->student('status-guard.student@example.test', $group);
        $supervisor = $this->user('status-guard.supervisor@example.test', ['supervisor'], $group);
        $proposal = $this->proposal($student, $supervisor, 'rejected');
        $approval = $proposal->approvals()->create([
            'reviewer_id' => $supervisor->id,
            'stage' => 'supervisor',
            'decision' => 'rejected',
            'comments' => 'Immutable final decision.',
            'reviewed_at' => now(),
        ]);
        Sanctum::actingAs($student);

        foreach (['draft', 'submitted', 'revision_requested'] as $attemptedStatus) {
            $this->putJson('/api/proposals/'.$proposal->id, $this->validProposalPayload([
                'title' => 'Attempted state transition',
                'status' => $attemptedStatus,
            ]))->assertConflict();
        }

        $this->assertDatabaseHas('proposals', [
            'id' => $proposal->id,
            'status' => 'rejected',
            'title' => 'Original title',
        ]);
        $this->assertDatabaseHas('proposal_approvals', [
            'id' => $approval->id,
            'decision' => 'rejected',
            'comments' => 'Immutable final decision.',
        ]);
        $this->assertDatabaseCount('proposal_approvals', 1);
    }

    public function test_rejected_proposal_files_are_kept_and_new_attachments_are_blocked(): void
    {
        Storage::fake('local');
        $group = $this->group();
        $student = $this->student('rejected-file.student@example.test', $group);
        $supervisor = $this->user('rejected-file.supervisor@example.test', ['supervisor'], $group);
        $proposal = $this->proposal($student, $supervisor, 'rejected');
        Storage::disk('local')->put('proposals/'.$proposal->id.'/existing.pdf', 'immutable evidence');
        $existingFile = $proposal->files()->create([
            'uploaded_by' => $student->id,
            'original_name' => 'existing.pdf',
            'stored_name' => 'existing.pdf',
            'file_path' => 'proposals/'.$proposal->id.'/existing.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 17,
            'file_type' => 'attachment',
        ]);
        Sanctum::actingAs($student);

        $this->post('/api/proposals/'.$proposal->id.'/files', [
            'file' => UploadedFile::fake()->create('new.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertConflict();
        $this->get('/api/proposals/'.$proposal->id.'/files/'.$existingFile->id.'/download')->assertOk();
        $this->assertDatabaseHas('proposal_files', ['id' => $existingFile->id, 'proposal_id' => $proposal->id]);
        $this->assertDatabaseCount('proposal_files', 1);
        Storage::disk('local')->assertExists('proposals/'.$proposal->id.'/existing.pdf');
    }

    public function test_supervisor_rejection_is_final_and_cannot_be_replaced_by_another_decision(): void
    {
        $group = $this->group();
        $student = $this->student('supervisor-reject.student@example.test', $group);
        $supervisor = $this->user('supervisor-reject.reviewer@example.test', ['supervisor', 'department_head'], $group);
        $proposal = $this->proposal($student, $supervisor, 'supervisor_review');
        Sanctum::actingAs($supervisor);

        $this->postJson('/api/proposals/'.$proposal->id.'/supervisor-review', [
            'decision' => 'rejected',
            'comments' => 'Final rejection from supervisor.',
        ])->assertOk()->assertJsonPath('proposal.status', 'rejected');

        $this->postJson('/api/proposals/'.$proposal->id.'/supervisor-review', [
            'decision' => 'approved',
        ])->assertConflict();
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id, 'status' => 'rejected']);
        $this->assertDatabaseCount('proposal_approvals', 1);
        $this->assertDatabaseHas('proposal_approvals', [
            'proposal_id' => $proposal->id,
            'decision' => 'rejected',
            'comments' => 'Final rejection from supervisor.',
        ]);
        $this->getJson('/api/supervisor/proposals')
            ->assertOk()
            ->assertJsonPath('proposals', [])
            ->assertJsonPath('statistics.rejected', 1)
            ->assertJsonFragment(['status' => 'rejected']);
    }

    public function test_department_head_rejection_is_final_and_review_history_cannot_be_rewritten(): void
    {
        $group = $this->group();
        $student = $this->student('head-reject.student@example.test', $group);
        $supervisor = $this->user('head-reject.supervisor@example.test', ['supervisor'], $group);
        $head = $this->user('head-reject.head@example.test', ['department_head'], $group);
        $proposal = $this->proposal($student, $supervisor, 'supervisor_approved');
        $supervisorDecision = $proposal->approvals()->create([
            'reviewer_id' => $supervisor->id,
            'stage' => 'supervisor',
            'decision' => 'approved',
            'comments' => 'Supervisor approved.',
            'reviewed_at' => now()->subHour(),
        ]);
        Sanctum::actingAs($head);

        $this->postJson('/api/proposals/'.$proposal->id.'/department-review', [
            'decision' => 'rejected',
            'comments' => 'Final rejection from department head.',
        ])->assertOk()->assertJsonPath('proposal.status', 'rejected');
        $this->postJson('/api/proposals/'.$proposal->id.'/department-review', [
            'decision' => 'revision_requested',
            'comments' => 'Try to reopen after final decision.',
        ])->assertConflict();

        $this->assertDatabaseHas('proposal_approvals', [
            'id' => $supervisorDecision->id,
            'decision' => 'approved',
            'comments' => 'Supervisor approved.',
        ]);
        $this->assertDatabaseHas('proposal_approvals', [
            'proposal_id' => $proposal->id,
            'stage' => 'department_head',
            'decision' => 'rejected',
            'comments' => 'Final rejection from department head.',
        ]);
        $this->assertDatabaseCount('proposal_approvals', 2);
        $this->getJson('/api/department-head/proposals')
            ->assertOk()
            ->assertJsonPath('proposals', [])
            ->assertJsonPath('statistics.rejected', 1)
            ->assertJsonFragment(['status' => 'rejected']);
    }

    public function test_needs_revision_can_be_edited_and_resubmitted_at_each_original_review_stage_without_losing_history(): void
    {
        $group = $this->group();
        $student = $this->student('revision.student@example.test', $group);
        $supervisor = $this->user('revision.supervisor@example.test', ['supervisor'], $group);
        $head = $this->user('revision.head@example.test', ['department_head'], $group);
        $proposal = $this->proposal($student, $supervisor, 'revision_requested', 'supervisor');
        $oldSupervisorRequest = $proposal->approvals()->create([
            'reviewer_id' => $supervisor->id,
            'stage' => 'supervisor',
            'decision' => 'revision_requested',
            'comments' => 'Please clarify the methodology.',
            'reviewed_at' => now()->subDay(),
        ]);
        Sanctum::actingAs($student);

        $this->putJson('/api/proposals/'.$proposal->id, $this->validProposalPayload([
            'title' => 'Revised after supervisor feedback',
            'status' => 'approved',
            'revision_stage' => 'department_head',
            'supervisor_id' => $head->id,
        ]))->assertOk()->assertJsonPath('proposal.status', 'supervisor_review');
        $this->assertDatabaseHas('proposals', [
            'id' => $proposal->id,
            'status' => 'supervisor_review',
            'revision_stage' => null,
            'supervisor_id' => $supervisor->id,
        ]);
        $this->assertDatabaseHas('proposal_approvals', [
            'id' => $oldSupervisorRequest->id,
            'decision' => 'revision_requested',
            'comments' => 'Please clarify the methodology.',
        ]);

        Sanctum::actingAs($supervisor);
        $this->postJson('/api/proposals/'.$proposal->id.'/supervisor-review', [
            'decision' => 'approved',
        ])->assertOk();

        Sanctum::actingAs($head);
        $this->postJson('/api/proposals/'.$proposal->id.'/department-review', [
            'decision' => 'revision_requested',
            'comments' => 'Please add the implementation schedule.',
        ])->assertOk();
        $headRequest = ProposalApproval::query()
            ->where('proposal_id', $proposal->id)
            ->where('stage', 'department_head')
            ->where('decision', 'revision_requested')
            ->firstOrFail();

        Sanctum::actingAs($student);
        $this->putJson('/api/proposals/'.$proposal->id, $this->validProposalPayload([
            'title' => 'Revised after department feedback',
        ]))->assertOk()->assertJsonPath('proposal.status', 'department_review');

        $this->assertDatabaseHas('proposals', [
            'id' => $proposal->id,
            'status' => 'department_review',
            'title' => 'Revised after department feedback',
            'revision_stage' => null,
        ]);
        $this->assertDatabaseHas('proposal_approvals', [
            'id' => $oldSupervisorRequest->id,
            'comments' => 'Please clarify the methodology.',
        ]);
        $this->assertDatabaseHas('proposal_approvals', [
            'id' => $headRequest->id,
            'comments' => 'Please add the implementation schedule.',
        ]);
        $this->assertDatabaseCount('proposal_approvals', 3);
    }

    public function test_student_can_submit_a_new_proposal_after_a_final_rejection(): void
    {
        $group = $this->group();
        $student = $this->student('new-after-reject.student@example.test', $group);
        $supervisor = $this->user('new-after-reject.supervisor@example.test', ['supervisor'], $group);
        $rejected = $this->proposal($student, $supervisor, 'rejected');
        Sanctum::actingAs($student);

        $response = $this->withHeader('Idempotency-Key', '277380a4-9ce8-4b35-8d75-14da4d42ee74')
            ->postJson('/api/proposals', $this->validProposalPayload([
                'supervisor_id' => $supervisor->id,
            ]))->assertCreated()->assertJsonPath('proposal.status', 'supervisor_review');

        $newId = $response->json('proposal.id');
        $this->assertNotSame($rejected->id, $newId);
        $this->assertDatabaseHas('proposals', ['id' => $rejected->id, 'status' => 'rejected']);
        $this->assertDatabaseHas('proposals', ['id' => $newId, 'student_id' => $student->id]);
    }

    public function test_non_owner_cannot_edit_or_resubmit_another_students_proposal(): void
    {
        $group = $this->group();
        $owner = $this->student('ownership.owner@example.test', $group);
        $other = $this->student('ownership.other@example.test', $group);
        $supervisor = $this->user('ownership.supervisor@example.test', ['supervisor'], $group);
        $proposal = $this->proposal($owner, $supervisor, 'revision_requested', 'supervisor');
        Sanctum::actingAs($other);

        $this->putJson('/api/proposals/'.$proposal->id, $this->validProposalPayload([
            'title' => 'Unauthorized attempt',
        ]))->assertNotFound();
        $this->assertDatabaseHas('proposals', [
            'id' => $proposal->id,
            'student_id' => $owner->id,
            'title' => 'Original title',
            'status' => 'revision_requested',
        ]);
    }

    private function group(): AcademicGroup
    {
        return AcademicGroup::query()->firstOrCreate(
            ['name' => 'مهندسی حرفه ای نرم افزار'],
            ['is_active' => true],
        );
    }

    private function student(string $email, AcademicGroup $group): User
    {
        $student = $this->user($email, ['student'], $group);
        StudentProfile::create([
            'user_id' => $student->id,
            'academic_group' => $group->name,
            'academic_group_id' => $group->id,
            'student_id' => 'STU-'.substr(md5($email), 0, 8),
            'semester_of_entry' => '1403-1',
            'field_of_study' => 'مهندسی نرم‌افزار',
            'specialization' => 'سامانه‌های نرم‌افزاری',
            'degree_level' => 'bachelor',
            'education_system' => 'day',
            'admission_year' => 1403,
            'completed_credits' => 72,
            'postal_address' => 'نشانی نمونه برای آزمون',
            'landline' => '02112345678',
            'mobile' => '09121234567',
        ]);

        return $student;
    }

    private function user(string $email, array $roles, AcademicGroup $group): User
    {
        return User::create([
            'name' => 'Proposal Workflow Test',
            'email' => $email,
            'password' => Hash::make('Workflow-Test-Password-82!'),
            'role' => $roles[0],
            'roles' => $roles,
            'academic_group' => $group->name,
            'academic_group_id' => $group->id,
            'is_active' => true,
        ]);
    }

    private function proposal(User $student, User $supervisor, string $status, ?string $revisionStage = null): Proposal
    {
        return Proposal::create([
            'student_id' => $student->id,
            'supervisor_id' => $supervisor->id,
            'title' => 'Original title',
            'project_description' => 'A sufficiently detailed description for the original proposal.',
            'methodology' => 'Original methodology',
            'status' => $status,
            'revision_stage' => $revisionStage,
            'submitted_at' => now(),
        ]);
    }

    private function validProposalPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Updated proposal title',
            'short_description' => 'Updated abstract',
            'objectives' => 'Updated objectives',
            'academic_semester' => 2,
            'academic_year' => 1405,
            'project_description' => str_repeat('Updated project description contains enough formal detail for review. ', 6),
            'methodology' => 'Updated methodology',
            'start_date' => '2027-01-10',
            'expected_end_date' => '2027-06-10',
            'beneficiary_community' => null,
            'required_facilities' => null,
            'additional_explanations' => null,
            'keywords' => ['one', 'two', 'three'],
        ], $overrides);
    }
}

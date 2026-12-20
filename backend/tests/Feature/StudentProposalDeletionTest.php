<?php

namespace Tests\Feature;

use App\Models\Proposal;
use App\Models\ProposalFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentProposalDeletionTest extends TestCase
{
    use RefreshDatabase;

    public function test_owner_can_delete_an_unsubmitted_draft_and_its_cascaded_rows(): void
    {
        $student = $this->createUser('draft.owner@example.test', ['student']);
        $proposal = $this->createProposal($student, 'draft');
        $keyword = $proposal->keywords()->create(['keyword' => 'draft keyword']);
        Sanctum::actingAs($student);

        $this->deleteJson('/api/proposals/'.$proposal->id)
            ->assertOk()
            ->assertJsonPath('success', true);

        $this->assertDatabaseMissing('proposals', ['id' => $proposal->id]);
        $this->assertDatabaseMissing('proposal_keywords', ['id' => $keyword->id]);
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'proposal.deleted',
            'target_id' => $proposal->id,
        ]);
    }

    public function test_student_cannot_delete_another_students_draft(): void
    {
        $owner = $this->createUser('draft.actual-owner@example.test', ['student']);
        $otherStudent = $this->createUser('draft.other-student@example.test', ['student']);
        $proposal = $this->createProposal($owner, 'draft');
        Sanctum::actingAs($otherStudent);

        $this->deleteJson('/api/proposals/'.$proposal->id)->assertNotFound();
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id]);
    }

    public function test_student_cannot_delete_a_proposal_already_referred_to_supervisor(): void
    {
        $student = $this->createUser('review.student@example.test', ['student']);
        $supervisor = $this->createUser('review.supervisor@example.test', ['supervisor']);
        $proposal = $this->createProposal($student, 'supervisor_review', $supervisor, now());
        Sanctum::actingAs($student);

        $this->deleteJson('/api/proposals/'.$proposal->id)->assertConflict();
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id]);
    }

    public function test_student_cannot_delete_a_draft_with_supervisor_assignment_or_review_history(): void
    {
        $student = $this->createUser('draft.assigned-student@example.test', ['student']);
        $supervisor = $this->createUser('draft.assigned-supervisor@example.test', ['supervisor']);
        $proposal = $this->createProposal($student, 'draft', $supervisor);
        $proposal->approvals()->create([
            'reviewer_id' => $supervisor->id,
            'stage' => 'supervisor',
            'decision' => 'pending',
        ]);
        Sanctum::actingAs($student);

        $this->deleteJson('/api/proposals/'.$proposal->id)->assertConflict();
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id]);
    }

    public function test_non_student_role_cannot_use_student_delete_endpoint(): void
    {
        $student = $this->createUser('draft.owner2@example.test', ['student']);
        $admin = $this->createUser('draft.admin@example.test', ['admin']);
        $proposal = $this->createProposal($student, 'draft');
        Sanctum::actingAs($admin);

        $this->deleteJson('/api/proposals/'.$proposal->id)->assertForbidden();
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id]);
    }

    public function test_deleting_an_unsubmitted_draft_removes_its_registered_physical_files(): void
    {
        Storage::fake('local');
        $student = $this->createUser('draft.with-file@example.test', ['student']);
        $proposal = $this->createProposal($student, 'draft');
        Storage::disk('local')->put('proposals/draft.pdf', 'draft file bytes');
        $proposal->files()->create([
            'uploaded_by' => $student->id,
            'original_name' => 'draft.pdf',
            'stored_name' => 'draft.pdf',
            'file_path' => 'proposals/draft.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 16,
            'file_type' => 'proposal_document',
        ]);
        Sanctum::actingAs($student);

        $this->deleteJson('/api/proposals/'.$proposal->id)->assertOk();

        Storage::disk('local')->assertMissing('proposals/draft.pdf');
        $this->assertDatabaseMissing('proposal_files', ['proposal_id' => $proposal->id]);
    }

    private function createUser(string $email, array $roles): User
    {
        return User::create([
            'name' => 'Test Account',
            'email' => $email,
            'password' => Hash::make('test-only-password'),
            'role' => $roles[0],
            'roles' => $roles,
            'is_active' => true,
        ]);
    }

    private function createProposal(
        User $student,
        string $status,
        ?User $supervisor = null,
        mixed $submittedAt = null,
    ): Proposal {
        return Proposal::create([
            'student_id' => $student->id,
            'supervisor_id' => $supervisor?->id,
            'title' => 'Test proposal',
            'project_description' => 'A test proposal description.',
            'methodology' => 'A test methodology.',
            'status' => $status,
            'submitted_at' => $submittedAt,
        ]);
    }
}

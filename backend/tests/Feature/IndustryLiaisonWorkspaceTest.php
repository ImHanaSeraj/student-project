<?php

namespace Tests\Feature;

use App\Models\AcademicGroup;
use App\Models\Proposal;
use App\Models\ProposalFile;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use ZipArchive;

class IndustryLiaisonWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    public function test_reset_only_removes_the_authenticated_liaisons_group_links_and_preserves_shared_records(): void
    {
        Storage::fake('local');
        $group = AcademicGroup::create(['name' => 'Workspace reset test group', 'is_active' => true]);
        $liaison = $this->createUser('reset.liaison@example.test', ['industry_liaison']);
        $otherLiaison = $this->createUser('reset.other@example.test', ['industry_liaison']);
        $student = $this->createUser('reset.student@example.test', ['student'], $group);
        $supervisor = $this->createUser('reset.supervisor@example.test', ['supervisor'], $group);
        $liaison->managedAcademicGroups()->sync([$group->id]);
        $otherLiaison->managedAcademicGroups()->sync([$group->id]);
        $proposal = $this->createApprovedProposal($student, $supervisor);
        $approval = $proposal->approvals()->create([
            'reviewer_id' => $supervisor->id,
            'stage' => 'supervisor',
            'decision' => 'approved',
            'reviewed_at' => now(),
        ]);
        Storage::disk('local')->put('proposals/shared-final.pdf', 'shared final proposal');
        $file = $proposal->files()->create([
            'uploaded_by' => $student->id,
            'original_name' => 'shared-final.pdf',
            'stored_name' => 'shared-final.pdf',
            'file_path' => 'proposals/shared-final.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 21,
            'file_type' => 'proposal_document',
        ]);

        Sanctum::actingAs($liaison);
        $this->postJson('/api/industry-liaison/reset', [
            'confirmation' => 'RESET INDUSTRY LIAISON',
        ])->assertOk()->assertJsonPath('success', true);

        $this->assertDatabaseMissing('industry_liaison_academic_group', [
            'industry_liaison_id' => $liaison->id,
            'academic_group_id' => $group->id,
        ]);
        $this->assertDatabaseHas('industry_liaison_academic_group', [
            'industry_liaison_id' => $otherLiaison->id,
            'academic_group_id' => $group->id,
        ]);
        $this->assertDatabaseHas('academic_groups', ['id' => $group->id]);
        $this->assertDatabaseHas('users', ['id' => $student->id]);
        $this->assertDatabaseHas('users', ['id' => $liaison->id]);
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id]);
        $this->assertDatabaseHas('proposal_approvals', ['id' => $approval->id]);
        $this->assertDatabaseHas('proposal_files', ['id' => $file->id]);
        Storage::disk('local')->assertExists('proposals/shared-final.pdf');
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'industry_liaison.workspace_reset',
            'actor_id' => $liaison->id,
        ]);
    }

    public function test_reset_rolls_back_group_assignments_when_audit_write_fails(): void
    {
        $group = AcademicGroup::create(['name' => 'Workspace rollback test group', 'is_active' => true]);
        $liaison = $this->createUser('reset.rollback@example.test', ['industry_liaison']);
        $liaison->managedAcademicGroups()->sync([$group->id]);
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER fail_workspace_reset_audit
            BEFORE INSERT ON activity_logs
            WHEN NEW.action = 'industry_liaison.workspace_reset'
            BEGIN
                SELECT RAISE(ABORT, 'audit write failed');
            END;
            SQL);
        Sanctum::actingAs($liaison);

        $this->withoutExceptionHandling();
        $failure = null;
        try {
            $this->postJson('/api/industry-liaison/reset', [
                'confirmation' => 'RESET INDUSTRY LIAISON',
            ]);
        } catch (\Throwable $exception) {
            $failure = $exception;
        }

        $this->assertNotNull($failure, 'The injected audit failure must abort the reset request.');
        $this->assertDatabaseHas('industry_liaison_academic_group', [
            'industry_liaison_id' => $liaison->id,
            'academic_group_id' => $group->id,
        ]);
    }

    public function test_reset_requires_role_and_exact_confirmation_phrase(): void
    {
        $group = AcademicGroup::create(['name' => 'Workspace auth test group', 'is_active' => true]);
        $liaison = $this->createUser('reset.validation@example.test', ['industry_liaison']);
        $liaison->managedAcademicGroups()->sync([$group->id]);
        $supervisor = $this->createUser('reset.not-liaison@example.test', ['supervisor']);

        Sanctum::actingAs($liaison);
        $this->postJson('/api/industry-liaison/reset', ['confirmation' => 'RESET'])
            ->assertUnprocessable();
        $this->assertDatabaseHas('industry_liaison_academic_group', [
            'industry_liaison_id' => $liaison->id,
            'academic_group_id' => $group->id,
        ]);

        Sanctum::actingAs($supervisor);
        $this->postJson('/api/industry-liaison/reset', [
            'confirmation' => 'RESET INDUSTRY LIAISON',
        ])->assertForbidden();
        $this->assertDatabaseHas('industry_liaison_academic_group', [
            'industry_liaison_id' => $liaison->id,
            'academic_group_id' => $group->id,
        ]);
    }

    public function test_liaison_can_list_and_download_only_real_files_for_managed_approved_proposals(): void
    {
        Storage::fake('local');
        $group = AcademicGroup::create(['name' => 'Workspace download test group', 'is_active' => true]);
        $liaison = $this->createUser('documents.liaison@example.test', ['industry_liaison']);
        $liaison->managedAcademicGroups()->sync([$group->id]);
        $student = $this->createUser('documents.student@example.test', ['student'], $group);
        $supervisor = $this->createUser('documents.supervisor@example.test', ['supervisor'], $group);
        $proposal = $this->createApprovedProposal($student, $supervisor);
        Storage::disk('local')->put('proposals/final-project.pdf', '%PDF-actual-test-content');
        $file = $proposal->files()->create([
            'uploaded_by' => $student->id,
            'original_name' => 'Final proposal.pdf',
            'stored_name' => 'final-project.pdf',
            'file_path' => 'proposals/final-project.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 24,
            'file_type' => 'proposal_document',
        ]);

        Sanctum::actingAs($liaison);
        $this->getJson("/api/industry-liaison/proposals/{$proposal->id}/files")
            ->assertOk()
            ->assertJsonPath('files.0.id', $file->id)
            ->assertJsonPath('files.0.original_name', 'Final proposal.pdf')
            ->assertJsonMissingPath('files.0.file_path');

        $this->get("/api/industry-liaison/proposals/{$proposal->id}/files/{$file->id}/download")
            ->assertOk()
            ->assertDownload('proposal-'.$proposal->id.'-Final proposal.pdf');
    }

    public function test_liaison_cannot_download_another_group_proposal_or_an_unapproved_proposal(): void
    {
        $managedGroup = AcademicGroup::create(['name' => 'Managed document group', 'is_active' => true]);
        $otherGroup = AcademicGroup::create(['name' => 'Outside document group', 'is_active' => true]);
        $liaison = $this->createUser('scope.liaison@example.test', ['industry_liaison']);
        $liaison->managedAcademicGroups()->sync([$managedGroup->id]);
        $student = $this->createUser('scope.student@example.test', ['student'], $otherGroup);
        $supervisor = $this->createUser('scope.supervisor@example.test', ['supervisor'], $otherGroup);
        $outsideProposal = $this->createApprovedProposal($student, $supervisor);
        Sanctum::actingAs($liaison);

        $this->getJson("/api/industry-liaison/proposals/{$outsideProposal->id}/files")
            ->assertNotFound();

        $managedStudent = $this->createUser('scope.managed-student@example.test', ['student'], $managedGroup);
        $draft = Proposal::create([
            'student_id' => $managedStudent->id,
            'title' => 'Unapproved proposal',
            'project_description' => 'Description',
            'methodology' => 'Method',
            'status' => 'draft',
        ]);
        $this->getJson("/api/industry-liaison/proposals/{$draft->id}/files")
            ->assertNotFound();
    }

    public function test_archive_contains_registered_documents_when_zip_support_is_installed(): void
    {
        if (!class_exists(ZipArchive::class)) {
            $this->markTestSkipped('PHP ZipArchive extension is required for archive downloads.');
        }

        Storage::fake('local');
        $group = AcademicGroup::create(['name' => 'Archive test group', 'is_active' => true]);
        $liaison = $this->createUser('archive.liaison@example.test', ['industry_liaison']);
        $liaison->managedAcademicGroups()->sync([$group->id]);
        $student = $this->createUser('archive.student@example.test', ['student'], $group);
        $supervisor = $this->createUser('archive.supervisor@example.test', ['supervisor'], $group);
        $proposal = $this->createApprovedProposal($student, $supervisor);
        Storage::disk('local')->put('proposals/approved.pdf', 'real proposal bytes');
        $proposal->files()->create([
            'uploaded_by' => $student->id,
            'original_name' => 'approved.pdf',
            'stored_name' => 'approved.pdf',
            'file_path' => 'proposals/approved.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 19,
            'file_type' => 'proposal_document',
        ]);
        Sanctum::actingAs($liaison);

        $this->get("/api/industry-liaison/proposals/{$proposal->id}/files/archive")
            ->assertOk()
            ->assertDownload('proposal-'.$proposal->id.'-documents.zip');
    }

    private function createUser(string $email, array $roles, ?AcademicGroup $group = null): User
    {
        return User::create([
            'name' => 'Test Account',
            'email' => $email,
            'password' => Hash::make('test-only-password'),
            'role' => $roles[0],
            'roles' => $roles,
            'academic_group_id' => $group?->id,
            'is_active' => true,
        ]);
    }

    private function createApprovedProposal(User $student, User $supervisor): Proposal
    {
        StudentProfile::create([
            'user_id' => $student->id,
            'academic_group_id' => $student->academic_group_id,
        ]);

        return Proposal::create([
            'student_id' => $student->id,
            'supervisor_id' => $supervisor->id,
            'title' => 'Approved test proposal',
            'project_description' => 'Actual approved project description.',
            'methodology' => 'Actual methodology.',
            'status' => 'approved',
            'submitted_at' => now(),
            'approved_at' => now(),
        ]);
    }
}

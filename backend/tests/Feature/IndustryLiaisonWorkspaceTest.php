<?php

namespace Tests\Feature;

use App\Models\AcademicGroup;
use App\Models\Proposal;
use App\Models\ProposalFile;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;
use ZipArchive;

class IndustryLiaisonWorkspaceTest extends TestCase
{
    use RefreshDatabase;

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
            ->assertDownload('proposal-'.$proposal->id.'-Final proposal.pdf')
            ->assertHeader('X-Content-Type-Options', 'nosniff');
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

        $proposal = Proposal::create([
            'student_id' => $student->id,
            'supervisor_id' => $supervisor->id,
            'title' => 'Approved test proposal',
            'project_description' => 'Actual approved project description.',
            'methodology' => 'Actual methodology.',
            'status' => 'approved',
            'submitted_at' => now(),
            'approved_at' => now(),
        ]);
        $proposal->industryEvents()->create([
            'event_type' => 'referral',
            'title' => 'ارجاع به ارتباط با صنعت',
            'description' => 'Final approval referral.',
            'occurred_at' => $proposal->approved_at,
            'administrative_status' => 'referred',
        ]);

        return $proposal;
    }
}

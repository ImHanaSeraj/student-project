<?php

namespace Tests\Feature;

use App\Models\AcademicGroup;
use App\Models\Proposal;
use App\Models\ProposalApproval;
use App\Models\ProposalFile;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SupervisorDashboardWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_supervisor_dashboard_returns_only_assigned_proposals_with_complete_review_material_and_history(): void
    {
        $group = $this->group('Group One');
        $student = $this->student('dashboard.student@example.test', $group);
        $supervisor = $this->staff('dashboard.supervisor@example.test', ['supervisor'], $group);
        $otherSupervisor = $this->staff('dashboard.other@example.test', ['supervisor'], $group);
        $proposal = $this->proposal($student, $supervisor, 'supervisor_review');
        $proposal->keywords()->createMany([
            ['keyword' => 'testing'],
            ['keyword' => 'workflow'],
            ['keyword' => 'review'],
        ]);
        $approval = $proposal->approvals()->create([
            'reviewer_id' => $supervisor->id,
            'stage' => 'supervisor',
            'decision' => 'revision_requested',
            'comments' => 'Please expand the methodology.',
            'reviewed_at' => now()->subDay(),
        ]);
        $this->proposal($student, $otherSupervisor, 'supervisor_review');
        Sanctum::actingAs($supervisor);

        $response = $this->getJson('/api/supervisor/proposals')
            ->assertOk()
            ->assertJsonCount(1, 'proposals')
            ->assertJsonPath('proposals.0.id', $proposal->id)
            ->assertJsonPath('proposals.0.short_description', 'Concise project summary.')
            ->assertJsonPath('proposals.0.objectives', 'Provide a verifiable outcome.')
            ->assertJsonPath('proposals.0.project_description', 'A comprehensive project description with all key elements.')
            ->assertJsonPath('proposals.0.methodology', 'Mixed-method research and evaluation.')
            ->assertJsonPath('proposals.0.academic_semester', 2)
            ->assertJsonPath('proposals.0.academic_year', 1405)
            ->assertJsonPath('proposals.0.approvals.0.comments', 'Please expand the methodology.')
            ->assertJsonPath('reviewHistory.0.id', $approval->id)
            ->assertJsonPath('reviewHistory.0.proposal.title', 'Complete workflow proposal')
            ->assertJsonPath('proposals.0.student.student_profile.student_id', $student->studentProfile->student_id)
            ->assertJsonPath('proposals.0.student.student_profile.specialization', 'Information Systems')
            ->assertJsonMissingPath('proposals.0.student.student_profile.mobile')
            ->assertJsonMissingPath('proposals.0.student.student_profile.landline')
            ->assertJsonMissingPath('proposals.0.student.student_profile.postal_address');

        $this->assertSame([], $response->json('proposals.0.files'));
        $this->assertSame('Group One', $response->json('proposals.0.academic_group.name'));
    }

    public function test_supervisor_revision_queue_omits_student_contact_details(): void
    {
        $group = $this->group('Revision privacy group');
        $student = $this->student('revision.privacy.student@example.test', $group);
        $supervisor = $this->staff('revision.privacy.supervisor@example.test', ['supervisor'], $group);
        $proposal = $this->proposal($student, $supervisor, 'revision_requested');
        $proposal->update(['revision_stage' => 'supervisor']);
        $this->assertDatabaseHas('proposals', [
            'id' => $proposal->id,
            'status' => 'revision_requested',
            'revision_stage' => 'supervisor',
        ]);
        Sanctum::actingAs($supervisor);

        $this->getJson('/api/supervisor/proposals')
            ->assertOk()
            ->assertJsonPath('revisionRequests.0.id', $proposal->id)
            ->assertJsonPath('revisionRequests.0.student.student_profile.student_id', $student->studentProfile->student_id)
            ->assertJsonMissingPath('revisionRequests.0.student.student_profile.mobile')
            ->assertJsonMissingPath('revisionRequests.0.student.student_profile.landline')
            ->assertJsonMissingPath('revisionRequests.0.student.student_profile.postal_address');
    }

    public function test_assigned_supervisor_can_read_proposal_files_but_another_supervisor_cannot(): void
    {
        $group = $this->group('File Group');
        $student = $this->student('file.dashboard.student@example.test', $group);
        $supervisor = $this->staff('file.dashboard.supervisor@example.test', ['supervisor'], $group);
        $otherSupervisor = $this->staff('file.dashboard.other@example.test', ['supervisor'], $group);
        $proposal = $this->proposal($student, $supervisor, 'supervisor_review');
        $diskName = config('filesystems.default');
        Storage::fake($diskName);
        Storage::disk($diskName)->put('proposals/'.$proposal->id.'/study.pdf', 'review copy');
        $file = ProposalFile::create([
            'proposal_id' => $proposal->id,
            'uploaded_by' => $student->id,
            'original_name' => 'study.pdf',
            'stored_name' => 'study.pdf',
            'file_path' => 'proposals/'.$proposal->id.'/study.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 11,
            'file_type' => 'proposal_document',
        ]);

        Sanctum::actingAs($supervisor);
        $this->getJson('/api/proposals/'.$proposal->id.'/files')
            ->assertOk()
            ->assertJsonPath('files.0.id', $file->id)
            ->assertJsonPath('files.0.original_name', 'study.pdf');
        $this->get('/api/proposals/'.$proposal->id.'/files/'.$file->id.'/download')
            ->assertOk()
            ->assertHeader('Content-Disposition');

        Sanctum::actingAs($otherSupervisor);
        $this->getJson('/api/proposals/'.$proposal->id.'/files')->assertNotFound();
        $this->get('/api/proposals/'.$proposal->id.'/files/'.$file->id.'/download')->assertNotFound();
    }

    public function test_supervisor_approval_routes_to_only_the_student_group_manager_and_keeps_multi_role_account(): void
    {
        $group = $this->group('Routing Group');
        $otherGroup = $this->group('Other Routing Group');
        $student = $this->student('routing.student@example.test', $group);
        $supervisor = $this->staff('routing.supervisor@example.test', ['supervisor', 'department_head'], $group);
        $head = $this->staff('routing.head@example.test', ['department_head'], $group);
        $otherHead = $this->staff('routing.other-head@example.test', ['department_head'], $otherGroup);
        $proposal = $this->proposal($student, $supervisor, 'supervisor_review');

        Sanctum::actingAs($supervisor);
        $this->getJson('/api/supervisor/proposals')->assertOk()->assertJsonPath('proposals.0.id', $proposal->id);
        $this->postJson('/api/proposals/'.$proposal->id.'/supervisor-review', [
            'decision' => 'approved',
            'comments' => 'Approved for department-level review.',
        ])->assertOk()->assertJsonPath('proposal.status', 'supervisor_approved');
        $this->assertSame(['supervisor', 'department_head'], $supervisor->fresh()->roleNames());

        Sanctum::actingAs($head);
        $this->getJson('/api/department-head/proposals')
            ->assertOk()
            ->assertJsonPath('proposals.0.id', $proposal->id)
            ->assertJsonPath('academic_group_id', $group->id);

        Sanctum::actingAs($otherHead);
        $this->getJson('/api/department-head/proposals')->assertOk()->assertJsonPath('proposals', []);
        $this->postJson('/api/proposals/'.$proposal->id.'/department-review', [
            'decision' => 'approved',
        ])->assertForbidden();

        Sanctum::actingAs($head);
        $this->postJson('/api/proposals/'.$proposal->id.'/department-review', [
            'decision' => 'approved',
            'comments' => 'Approved by the manager of the student group.',
        ])->assertOk()->assertJsonPath('proposal.status', 'approved');
        $this->assertDatabaseHas('proposal_approvals', [
            'proposal_id' => $proposal->id,
            'reviewer_id' => $supervisor->id,
            'stage' => 'supervisor',
            'decision' => 'approved',
        ]);
        $this->assertDatabaseHas('proposal_approvals', [
            'proposal_id' => $proposal->id,
            'reviewer_id' => $head->id,
            'stage' => 'department_head',
            'decision' => 'approved',
        ]);
        $this->assertDatabaseCount('proposal_approvals', 2);
    }

    private function group(string $name): AcademicGroup
    {
        return AcademicGroup::query()->create(['name' => $name, 'is_active' => true]);
    }

    private function staff(string $email, array $roles, AcademicGroup $group): User
    {
        return User::create([
            'name' => 'Workflow Staff',
            'email' => $email,
            'password' => Hash::make('Workflow-Test-Password-82!'),
            'role' => $roles[0],
            'roles' => $roles,
            'academic_group' => $group->name,
            'academic_group_id' => $group->id,
            'is_active' => true,
        ]);
    }

    private function student(string $email, AcademicGroup $group): User
    {
        $student = $this->staff($email, ['student'], $group);
        StudentProfile::create([
            'user_id' => $student->id,
            'academic_group' => $group->name,
            'academic_group_id' => $group->id,
            'student_id' => 'STU-'.substr(md5($email), 0, 8),
            'semester_of_entry' => '1403-1',
            'field_of_study' => 'Software Engineering',
            'specialization' => 'Information Systems',
            'degree_level' => 'bachelor',
            'education_system' => 'day',
            'admission_year' => 1403,
            'completed_credits' => 70,
            'postal_address' => 'Test address',
            'landline' => '02112345678',
            'mobile' => '09121234567',
        ]);

        return $student;
    }

    private function proposal(User $student, User $supervisor, string $status): Proposal
    {
        return Proposal::create([
            'student_id' => $student->id,
            'supervisor_id' => $supervisor->id,
            'academic_group_id' => $student->academic_group_id,
            'academic_semester' => 2,
            'academic_year' => 1405,
            'title' => 'Complete workflow proposal',
            'short_description' => 'Concise project summary.',
            'objectives' => 'Provide a verifiable outcome.',
            'project_description' => 'A comprehensive project description with all key elements.',
            'methodology' => 'Mixed-method research and evaluation.',
            'start_date' => '2027-01-10',
            'expected_end_date' => '2027-06-10',
            'beneficiary_community' => 'Local community',
            'required_facilities' => 'Laboratory access',
            'additional_explanations' => 'No additional notes.',
            'status' => $status,
            'submitted_at' => now(),
        ]);
    }
}

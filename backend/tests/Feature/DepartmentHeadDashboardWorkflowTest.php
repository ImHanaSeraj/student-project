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

class DepartmentHeadDashboardWorkflowTest extends TestCase
{
    use RefreshDatabase;

    public function test_department_head_queue_is_group_scoped_and_includes_full_proposal_student_supervisor_history_and_files(): void
    {
        Storage::fake('local');
        $group = $this->group();
        $otherGroup = $this->group('گروه دیگر');
        $head = $this->user('dashboard.head@example.test', ['department_head'], $group);
        $student = $this->student('dashboard.student@example.test', $group);
        $supervisor = $this->user('dashboard.supervisor@example.test', ['supervisor'], $group);
        $approvedBySupervisor = $this->proposal($student, $supervisor, 'supervisor_approved');
        $supervisorApproval = $this->approval($approvedBySupervisor, $supervisor, 'supervisor', 'approved', 'تأیید استاد');
        $file = $approvedBySupervisor->files()->create([
            'uploaded_by' => $student->id,
            'original_name' => 'proposal-document.pdf',
            'stored_name' => 'proposal-document.pdf',
            'file_path' => 'proposals/'.$approvedBySupervisor->id.'/proposal-document.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 23,
            'file_type' => 'proposal_document',
        ]);
        Storage::disk('local')->put($file->file_path, 'private review document');

        $notYetReviewed = $this->proposal(
            $this->student('dashboard.unreviewed@example.test', $group),
            $supervisor,
            'supervisor_review',
        );
        $outsideGroup = $this->proposal(
            $this->student('dashboard.outside@example.test', $otherGroup),
            $this->user('dashboard.outside-supervisor@example.test', ['supervisor'], $otherGroup),
            'supervisor_approved',
        );
        $this->approval($outsideGroup, $outsideGroup->supervisor, 'supervisor', 'approved', 'تأیید گروه دیگر');
        Sanctum::actingAs($head);

        $response = $this->getJson('/api/department-head/proposals')
            ->assertOk()
            ->assertJsonPath('academic_group', $group->name)
            ->assertJsonCount(1, 'proposals')
            ->assertJsonPath('proposals.0.id', $approvedBySupervisor->id)
            ->assertJsonPath('proposals.0.title', 'Workflow proposal')
            ->assertJsonPath('proposals.0.short_description', 'Concise project summary.')
            ->assertJsonPath('proposals.0.objectives', 'Provide a verifiable outcome.')
            ->assertJsonPath('proposals.0.project_description', 'A complete description for dashboard review.')
            ->assertJsonPath('proposals.0.methodology', 'Mixed-method research and evaluation.')
            ->assertJsonPath('proposals.0.student.name', $student->name)
            ->assertJsonPath('proposals.0.student.student_profile.student_id', $student->studentProfile->student_id)
            ->assertJsonPath('proposals.0.student.student_profile.field_of_study', 'مهندسی نرم‌افزار')
            ->assertJsonPath('proposals.0.student.student_profile.specialization', 'سامانه‌های اطلاعاتی')
            ->assertJsonPath('proposals.0.student.student_profile.degree_level', 'bachelor')
            ->assertJsonPath('proposals.0.student.student_profile.education_system', 'day')
            ->assertJsonPath('proposals.0.student.student_profile.admission_year', 1403)
            ->assertJsonPath('proposals.0.student.student_profile.completed_credits', 75)
            ->assertJsonMissingPath('proposals.0.student.email')
            ->assertJsonMissingPath('proposals.0.student.academic_group')
            ->assertJsonMissingPath('proposals.0.student.academic_group_id')
            ->assertJsonMissingPath('proposals.0.student.student_profile.mobile')
            ->assertJsonMissingPath('proposals.0.student.student_profile.landline')
            ->assertJsonMissingPath('proposals.0.student.student_profile.postal_address')
            ->assertJsonMissingPath('proposals.0.student.student_profile.semester_of_entry')
            ->assertJsonPath('proposals.0.supervisor.email', $supervisor->email)
            ->assertJsonPath('proposals.0.approvals.0.id', $supervisorApproval->id)
            ->assertJsonPath('proposals.0.files.0.id', $file->id)
            ->assertJsonMissingPath('proposals.0.files.0.file_path');

        $this->assertNotContains($notYetReviewed->id, collect($response->json('proposals'))->pluck('id')->all());
        $this->assertNotContains($outsideGroup->id, collect($response->json('proposals'))->pluck('id')->all());
        $this->getJson('/api/proposals/'.$approvedBySupervisor->id.'/files')
            ->assertOk()
            ->assertJsonPath('files.0.id', $file->id);
        $this->get('/api/proposals/'.$approvedBySupervisor->id.'/files/'.$file->id.'/download')
            ->assertOk()
            ->assertHeader('Content-Disposition');
    }

    public function test_proposal_without_supervisor_approval_is_hidden_and_cannot_be_reviewed(): void
    {
        $group = $this->group();
        $head = $this->user('preapproval.head@example.test', ['department_head'], $group);
        $supervisor = $this->user('preapproval.supervisor@example.test', ['supervisor'], $group);
        $proposal = $this->proposal($this->student('preapproval.student@example.test', $group), $supervisor, 'supervisor_review');
        Sanctum::actingAs($head);

        $this->getJson('/api/department-head/proposals')
            ->assertOk()
            ->assertJsonPath('proposals', []);
        $this->getJson('/api/proposals/'.$proposal->id.'/files')->assertNotFound();
        $this->postJson('/api/proposals/'.$proposal->id.'/department-review', [
            'decision' => 'approved',
        ])->assertConflict();
        $this->assertDatabaseCount('proposal_approvals', 0);
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id, 'status' => 'supervisor_review']);
    }

    public function test_unrelated_department_head_cannot_list_or_decide_on_another_groups_proposal(): void
    {
        $group = $this->group();
        $otherGroup = $this->group('گروه خارج از دسترس');
        $head = $this->user('outside.head@example.test', ['department_head'], $otherGroup);
        $supervisor = $this->user('outside.proposal-supervisor@example.test', ['supervisor'], $group);
        $student = $this->student('outside.proposal-student@example.test', $group);
        $proposal = $this->proposal($student, $supervisor, 'supervisor_approved');
        $this->approval($proposal, $supervisor, 'supervisor', 'approved', 'Approved');
        Sanctum::actingAs($head);

        $this->getJson('/api/department-head/proposals')
            ->assertOk()
            ->assertJsonPath('proposals', [])
            ->assertJsonPath('reviewHistory', []);
        $this->getJson('/api/proposals/'.$proposal->id.'/files')->assertNotFound();
        $this->postJson('/api/proposals/'.$proposal->id.'/department-review', [
            'decision' => 'approved',
        ])->assertForbidden();
        $this->assertDatabaseCount('proposal_approvals', 1);
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id, 'status' => 'supervisor_approved']);
    }

    public function test_historical_proposal_stays_with_its_submission_group_after_student_profile_changes(): void
    {
        $submissionGroup = $this->group('Original submission group');
        $currentProfileGroup = $this->group('Student current profile group');
        $originalHead = $this->user('frozen-group.original-head@example.test', ['department_head'], $submissionGroup);
        $newGroupHead = $this->user('frozen-group.new-head@example.test', ['department_head'], $currentProfileGroup);
        $student = $this->student('frozen-group.student@example.test', $submissionGroup);
        $supervisor = $this->user('frozen-group.supervisor@example.test', ['supervisor'], $submissionGroup);
        $proposal = $this->proposal($student, $supervisor, 'supervisor_approved');
        $this->approval($proposal, $supervisor, 'supervisor', 'approved', 'Approved in the original group.');

        // A profile transfer must not silently move an already-submitted case.
        $student->update([
            'academic_group' => $currentProfileGroup->name,
            'academic_group_id' => $currentProfileGroup->id,
        ]);
        $student->studentProfile()->update([
            'academic_group' => $currentProfileGroup->name,
            'academic_group_id' => $currentProfileGroup->id,
        ]);

        Sanctum::actingAs($originalHead);
        $this->getJson('/api/department-head/proposals')
            ->assertOk()
            ->assertJsonPath('proposals.0.id', $proposal->id);
        $this->getJson('/api/proposals/'.$proposal->id.'/files')->assertOk();

        Sanctum::actingAs($newGroupHead);
        $this->getJson('/api/department-head/proposals')
            ->assertOk()
            ->assertJsonPath('proposals', []);
        $this->getJson('/api/proposals/'.$proposal->id.'/files')->assertNotFound();
        $this->postJson('/api/proposals/'.$proposal->id.'/department-review', [
            'decision' => 'approved',
        ])->assertForbidden();
        $this->assertDatabaseHas('proposals', [
            'id' => $proposal->id,
            'academic_group_id' => $submissionGroup->id,
            'status' => 'supervisor_approved',
        ]);
    }

    public function test_approval_stores_decision_time_and_comments_then_removes_proposal_from_review_queue(): void
    {
        $group = $this->group();
        $head = $this->user('approve.head@example.test', ['department_head'], $group);
        $supervisor = $this->user('approve.supervisor@example.test', ['supervisor'], $group);
        $proposal = $this->proposal($this->student('approve.student@example.test', $group), $supervisor, 'supervisor_approved');
        $supervisorDecision = $this->approval($proposal, $supervisor, 'supervisor', 'approved', 'Scientific approval.');
        Sanctum::actingAs($head);

        $this->postJson('/api/proposals/'.$proposal->id.'/department-review', [
            'decision' => 'approved',
            'comments' => 'Approved by the relevant department head.',
        ])->assertOk()->assertJsonPath('proposal.status', 'approved');

        $this->assertDatabaseHas('proposals', [
            'id' => $proposal->id,
            'status' => 'approved',
        ]);
        $this->assertNotNull($proposal->fresh()->approved_at);
        $this->assertDatabaseHas('proposal_approvals', [
            'id' => $supervisorDecision->id,
            'decision' => 'approved',
            'comments' => 'Scientific approval.',
        ]);
        $this->assertDatabaseHas('proposal_approvals', [
            'proposal_id' => $proposal->id,
            'reviewer_id' => $head->id,
            'stage' => 'department_head',
            'decision' => 'approved',
            'comments' => 'Approved by the relevant department head.',
        ]);
        $this->assertNotNull(ProposalApproval::query()
            ->where('proposal_id', $proposal->id)
            ->where('stage', 'department_head')
            ->value('reviewed_at'));
        $this->getJson('/api/department-head/proposals')
            ->assertOk()
            ->assertJsonPath('proposals', []);
    }

    public function test_rejection_requires_a_reason_is_final_and_preserves_prior_approvals(): void
    {
        $group = $this->group();
        $head = $this->user('reject.head@example.test', ['department_head'], $group);
        $student = $this->student('reject.student@example.test', $group);
        $supervisor = $this->user('reject.supervisor@example.test', ['supervisor'], $group);
        $proposal = $this->proposal($student, $supervisor, 'supervisor_approved');
        $supervisorDecision = $this->approval($proposal, $supervisor, 'supervisor', 'approved', 'Earlier approval stays.');
        Sanctum::actingAs($head);

        $this->postJson('/api/proposals/'.$proposal->id.'/department-review', [
            'decision' => 'rejected',
        ])->assertUnprocessable()->assertJsonValidationErrors('comments');
        $this->postJson('/api/proposals/'.$proposal->id.'/department-review', [
            'decision' => 'rejected',
            'comments' => 'The proposal does not meet the group criteria.',
        ])->assertOk()->assertJsonPath('proposal.status', 'rejected');
        $this->postJson('/api/proposals/'.$proposal->id.'/department-review', [
            'decision' => 'approved',
            'comments' => 'Attempt to reopen final rejection.',
        ])->assertConflict();

        $this->assertDatabaseHas('proposal_approvals', [
            'id' => $supervisorDecision->id,
            'comments' => 'Earlier approval stays.',
        ]);
        $this->assertDatabaseHas('proposal_approvals', [
            'proposal_id' => $proposal->id,
            'decision' => 'rejected',
            'comments' => 'The proposal does not meet the group criteria.',
        ]);
        $this->assertDatabaseCount('proposal_approvals', 2);
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id, 'status' => 'rejected']);
        Sanctum::actingAs($student);
        $this->putJson('/api/proposals/'.$proposal->id, $this->validProposalPayload())->assertConflict();
    }

    public function test_revision_requires_reason_and_resubmission_returns_same_proposal_to_department_review(): void
    {
        $group = $this->group();
        $head = $this->user('revision.head@example.test', ['department_head'], $group);
        $student = $this->student('revision.student@example.test', $group);
        $supervisor = $this->user('revision.supervisor@example.test', ['supervisor'], $group);
        $proposal = $this->proposal($student, $supervisor, 'supervisor_approved');
        $this->approval($proposal, $supervisor, 'supervisor', 'approved', 'Supervisor approved.');
        Sanctum::actingAs($head);

        $this->postJson('/api/proposals/'.$proposal->id.'/department-review', [
            'decision' => 'revision_requested',
        ])->assertUnprocessable()->assertJsonValidationErrors('comments');
        $this->postJson('/api/proposals/'.$proposal->id.'/department-review', [
            'decision' => 'revision_requested',
            'comments' => 'Please add the requested implementation schedule.',
        ])->assertOk()->assertJsonPath('proposal.status', 'revision_requested');
        $this->assertDatabaseHas('proposals', [
            'id' => $proposal->id,
            'status' => 'revision_requested',
            'revision_stage' => 'department_head',
        ]);

        Sanctum::actingAs($student);
        $this->putJson('/api/proposals/'.$proposal->id, $this->validProposalPayload([
            'title' => 'Same proposal after manager feedback',
        ]))->assertOk()->assertJsonPath('proposal.status', 'department_review');

        $this->assertDatabaseHas('proposals', [
            'id' => $proposal->id,
            'status' => 'department_review',
            'title' => 'Same proposal after manager feedback',
            'revision_stage' => null,
        ]);
        $this->assertDatabaseHas('proposal_approvals', [
            'proposal_id' => $proposal->id,
            'stage' => 'department_head',
            'decision' => 'revision_requested',
            'comments' => 'Please add the requested implementation schedule.',
        ]);
        $this->assertDatabaseCount('proposal_approvals', 2);
        Sanctum::actingAs($head);
        $this->getJson('/api/department-head/proposals')->assertOk()->assertJsonPath('proposals.0.id', $proposal->id);
    }

    public function test_department_head_history_remains_visible_after_revision_leaves_the_pending_queue(): void
    {
        $group = $this->group();
        $head = $this->user('history.head@example.test', ['department_head'], $group);
        $supervisor = $this->user('history.supervisor@example.test', ['supervisor'], $group);
        $proposal = $this->proposal($this->student('history.student@example.test', $group), $supervisor, 'revision_requested', 'department_head');
        $supervisorDecision = $this->approval($proposal, $supervisor, 'supervisor', 'approved', 'Supervisor decision remains visible.');
        $headDecision = $this->approval($proposal, $head, 'department_head', 'revision_requested', 'Manager feedback remains visible.');
        Sanctum::actingAs($head);

        $this->getJson('/api/department-head/proposals')
            ->assertOk()
            ->assertJsonPath('proposals', [])
            ->assertJsonPath('reviewHistory.0.id', $headDecision->id)
            ->assertJsonPath('reviewHistory.0.comments', 'Manager feedback remains visible.')
            ->assertJsonFragment([
                'id' => $supervisorDecision->id,
                'comments' => 'Supervisor decision remains visible.',
            ]);
    }

    public function test_final_department_approval_appears_only_in_the_linked_liaisons_queue(): void
    {
        $group = $this->group();
        $otherGroup = $this->group('گروه دوم برای صنعت');
        $head = $this->user('liaison-route.head@example.test', ['department_head'], $group);
        $liaison = $this->user('liaison-route.liaison@example.test', ['industry_liaison']);
        $unrelatedLiaison = $this->user('liaison-route.other@example.test', ['industry_liaison']);
        $liaison->managedAcademicGroups()->sync([$group->id]);
        $student = $this->student('liaison-route.student@example.test', $group);
        $supervisor = $this->user('liaison-route.supervisor@example.test', ['supervisor'], $group);
        $proposal = $this->proposal($student, $supervisor, 'supervisor_approved');
        $this->approval($proposal, $supervisor, 'supervisor', 'approved', 'Supervisor approved.');
        $otherStudent = $this->student('liaison-route.other-student@example.test', $otherGroup);
        $otherSupervisor = $this->user('liaison-route.other-supervisor@example.test', ['supervisor'], $otherGroup);
        $otherProposal = $this->proposal($otherStudent, $otherSupervisor, 'approved');
        $otherProposal->update(['approved_at' => now()]);
        Sanctum::actingAs($head);
        $this->postJson('/api/proposals/'.$proposal->id.'/department-review', [
            'decision' => 'approved',
            'comments' => 'Approved and forwarded to the linked liaison.',
        ])->assertOk();

        Sanctum::actingAs($liaison);
        $this->getJson('/api/academic-staff/approved-proposals')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('proposals.0.id', $proposal->id);
        $this->postJson('/api/proposals/'.$proposal->id.'/department-review', [
            'decision' => 'rejected',
            'comments' => 'A liaison cannot make academic decisions.',
        ])->assertForbidden();

        Sanctum::actingAs($unrelatedLiaison);
        $this->getJson('/api/academic-staff/approved-proposals')
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('proposals', []);
    }

    public function test_supervisor_and_department_head_roles_remain_active_on_the_same_account(): void
    {
        $group = $this->group();
        $multiRole = $this->user('multi-role.head@example.test', ['supervisor', 'department_head'], $group);
        $studentForSupervisorQueue = $this->student('multi-role.supervisor-student@example.test', $group);
        $supervisedProposal = $this->proposal($studentForSupervisorQueue, $multiRole, 'supervisor_review');
        $studentForHeadQueue = $this->student('multi-role.head-student@example.test', $group);
        $otherSupervisor = $this->user('multi-role.assigned-supervisor@example.test', ['supervisor'], $group);
        $departmentProposal = $this->proposal($studentForHeadQueue, $otherSupervisor, 'supervisor_approved');
        $this->approval($departmentProposal, $otherSupervisor, 'supervisor', 'approved', 'Ready for department head.');
        Sanctum::actingAs($multiRole);

        $this->getJson('/api/supervisor/proposals')
            ->assertOk()
            ->assertJsonPath('proposals.0.id', $supervisedProposal->id);
        $this->getJson('/api/department-head/proposals')
            ->assertOk()
            ->assertJsonPath('proposals.0.id', $departmentProposal->id);
        $this->assertSame(['supervisor', 'department_head'], $multiRole->fresh()->roleNames());
    }

    private function group(string $name = 'مهندسی حرفه ای نرم افزار'): AcademicGroup
    {
        return AcademicGroup::query()->firstOrCreate(['name' => $name], ['is_active' => true]);
    }

    private function user(string $email, array $roles, ?AcademicGroup $group = null): User
    {
        return User::create([
            'name' => 'Department Workflow Test User',
            'email' => $email,
            'password' => Hash::make('Department-Workflow-Test-Password-82!'),
            'role' => $roles[0],
            'roles' => $roles,
            'academic_group' => $group?->name,
            'academic_group_id' => $group?->id,
            'is_active' => true,
        ]);
    }

    private function student(string $email, AcademicGroup $group): User
    {
        $student = $this->user($email, ['student'], $group);
        StudentProfile::create([
            'user_id' => $student->id,
            'academic_group' => $group->name,
            'academic_group_id' => $group->id,
            'student_id' => 'STU-'.substr(md5($email), 0, 10),
            'semester_of_entry' => '1403-1',
            'field_of_study' => 'مهندسی نرم‌افزار',
            'specialization' => 'سامانه‌های اطلاعاتی',
            'degree_level' => 'bachelor',
            'education_system' => 'day',
            'admission_year' => 1403,
            'completed_credits' => 75,
            'postal_address' => 'نشانی آزمون',
            'landline' => '02112345678',
            'mobile' => '09121234567',
        ]);

        return $student;
    }

    private function proposal(User $student, User $supervisor, string $status, ?string $revisionStage = null): Proposal
    {
        return Proposal::create([
            'student_id' => $student->id,
            'supervisor_id' => $supervisor->id,
            'academic_group_id' => $student->academic_group_id,
            'academic_semester' => 2,
            'academic_year' => 1405,
            'title' => 'Workflow proposal',
            'short_description' => 'Concise project summary.',
            'objectives' => 'Provide a verifiable outcome.',
            'project_description' => 'A complete description for dashboard review.',
            'methodology' => 'Mixed-method research and evaluation.',
            'start_date' => '2027-01-10',
            'expected_end_date' => '2027-06-10',
            'beneficiary_community' => 'Local community',
            'required_facilities' => 'Laboratory access',
            'additional_explanations' => 'Operational details for the project.',
            'status' => $status,
            'revision_stage' => $revisionStage,
            'submitted_at' => now(),
        ]);
    }

    private function approval(Proposal $proposal, User $reviewer, string $stage, string $decision, string $comments): ProposalApproval
    {
        return $proposal->approvals()->create([
            'reviewer_id' => $reviewer->id,
            'stage' => $stage,
            'decision' => $decision,
            'comments' => $comments,
            'reviewed_at' => now()->subMinute(),
        ]);
    }

    private function validProposalPayload(array $overrides = []): array
    {
        return array_merge([
            'title' => 'Revised manager-stage proposal',
            'short_description' => 'Updated concise summary.',
            'objectives' => 'Updated verifiable objectives.',
            'academic_semester' => 2,
            'academic_year' => 1405,
            'project_description' => str_repeat('The updated project description contains sufficient formal detail for review. ', 6),
            'methodology' => 'Updated methodology with measurable evaluation.',
            'start_date' => '2027-02-10',
            'expected_end_date' => '2027-07-10',
            'beneficiary_community' => 'Updated community',
            'required_facilities' => 'Updated facilities',
            'additional_explanations' => 'Updated notes',
            'keywords' => ['workflow', 'evaluation', 'service'],
        ], $overrides);
    }
}

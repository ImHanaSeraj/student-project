<?php

namespace Tests\Feature;

use App\Models\AcademicGroup;
use App\Models\Proposal;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\TestCase;

class IndustryLiaisonAdministrativeTrackingTest extends TestCase
{
    use RefreshDatabase;

    public function test_liaison_list_contains_only_approved_referred_cases_in_managed_groups_and_keeps_academic_history_read_only(): void
    {
        [$liaison, $group, $student, $supervisor, $head] = $this->managedFixture('list');
        $visible = $this->createProposal($student, $supervisor, 'approved', true);
        $visible->approvals()->create([
            'reviewer_id' => $head->id,
            'stage' => 'department_head',
            'decision' => 'approved',
            'comments' => 'Approved with immutable notes.',
            'reviewed_at' => now(),
        ]);
        $this->createProposal($student, $supervisor, 'approved', false);
        $this->createProposal($student, $supervisor, 'draft', true);

        $outsideGroup = AcademicGroup::create(['name' => 'Outside tracking group', 'is_active' => true]);
        $outsideStudent = $this->user('tracking.outside.student@example.test', ['student'], $outsideGroup);
        $outsideSupervisor = $this->user('tracking.outside.supervisor@example.test', ['supervisor'], $outsideGroup);
        $this->createProposal($outsideStudent, $outsideSupervisor, 'approved', true);

        Sanctum::actingAs($liaison);
        $this->getJson('/api/academic-staff/approved-proposals')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('proposals.0.id', $visible->id)
            ->assertJsonPath('proposals.0.student.student_profile.student_id', $student->studentProfile->student_id)
            ->assertJsonPath('proposals.0.approvals.0.comments', 'Approved with immutable notes.')
            ->assertJsonPath('proposals.0.industry_events.0.event_type', 'referral')
            ->assertJsonMissingPath('proposals.0.student.student_profile.mobile')
            ->assertJsonMissingPath('proposals.0.student.student_profile.landline')
            ->assertJsonMissingPath('proposals.0.student.student_profile.postal_address');

        $this->postJson("/api/industry-liaison/proposals/{$visible->id}/tracking-events", [
            'event_type' => 'status',
            'administrative_status' => 'in_progress',
            'occurred_at' => now()->toDateTimeString(),
        ])->assertCreated();
        $this->postJson("/api/proposals/{$visible->id}/department-review", [
            'decision' => 'rejected',
            'comments' => 'This must not be accepted from the liaison role.',
        ])->assertForbidden();

        $this->assertDatabaseHas('proposal_approvals', [
            'proposal_id' => $visible->id,
            'reviewer_id' => $head->id,
            'decision' => 'approved',
            'comments' => 'Approved with immutable notes.',
        ]);
        $this->assertDatabaseHas('proposals', ['id' => $visible->id, 'status' => 'approved']);
        $this->assertSame('list tracking group', $group->name);
    }

    public function test_followups_status_changes_and_corrected_final_results_are_independent_append_only_events(): void
    {
        [$liaison, , $student, $supervisor] = $this->managedFixture('events');
        $proposal = $this->createProposal($student, $supervisor, 'approved', true);
        Sanctum::actingAs($liaison);

        $followUp = $this->postJson("/api/industry-liaison/proposals/{$proposal->id}/tracking-events", [
            'event_type' => 'follow_up',
            'action_type' => 'meeting',
            'title' => 'جلسه هماهنگی',
            'description' => 'شرح پیگیری مستقل',
            'occurred_at' => '2026-12-10 09:30:00',
            'related_party' => 'سازمان همکار',
            'outcome' => 'تعیین جلسه بعدی',
        ])->assertCreated()->assertJsonPath('event.actor_name', $liaison->name);
        $followUpId = $followUp->json('event.id');

        $this->postJson("/api/industry-liaison/proposals/{$proposal->id}/tracking-events", [
            'event_type' => 'status',
            'administrative_status' => 'awaiting_response',
            'description' => 'منتظر پاسخ رسمی',
            'occurred_at' => '2026-12-11 12:00:00',
        ])->assertCreated();

        $firstResult = $this->postJson("/api/industry-liaison/proposals/{$proposal->id}/tracking-events", [
            'event_type' => 'final_result',
            'result_status' => 'partially_successful',
            'outcome' => 'بخشی از همکاری انجام شد.',
            'related_party' => 'سازمان همکار',
            'occurred_at' => '2026-12-12 13:00:00',
        ])->assertCreated();
        $firstResultId = $firstResult->json('event.id');

        $secondResult = $this->postJson("/api/industry-liaison/proposals/{$proposal->id}/tracking-events", [
            'event_type' => 'final_result',
            'result_status' => 'successful',
            'outcome' => 'با تکمیل پیگیری، همکاری به نتیجه رسید.',
            'occurred_at' => '2026-12-13 15:00:00',
        ])->assertCreated();

        $this->assertDatabaseHas('proposal_industry_events', [
            'id' => $followUpId,
            'event_type' => 'follow_up',
            'action_type' => 'meeting',
            'related_party' => 'سازمان همکار',
            'actor_id' => $liaison->id,
        ]);
        $this->assertDatabaseHas('proposal_industry_events', ['id' => $firstResultId, 'result_status' => 'partially_successful']);
        $this->assertDatabaseHas('proposal_industry_events', ['id' => $secondResult->json('event.id'), 'result_status' => 'successful']);
        $this->assertSame(5, $proposal->industryEvents()->count(), 'Referral and all four later entries must remain in history.');
        $this->assertFalse(\Illuminate\Support\Facades\Schema::hasColumn('proposal_industry_events', 'updated_at'));

        $event = $proposal->industryEvents()->findOrFail($followUpId);
        try {
            $event->update(['description' => 'rewrite attempt']);
            $this->fail('Historical event updates must be rejected.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('append-only', $exception->getMessage());
        }
        try {
            $event->delete();
            $this->fail('Historical event deletion must be rejected.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('permanent', $exception->getMessage());
        }
        $this->assertDatabaseHas('proposal_industry_events', ['id' => $followUpId, 'description' => 'شرح پیگیری مستقل']);
    }

    public function test_liaison_scope_uses_the_proposal_submission_group_not_a_later_student_profile_change(): void
    {
        $originalGroup = AcademicGroup::create(['name' => 'Original liaison group', 'is_active' => true]);
        $newGroup = AcademicGroup::create(['name' => 'Transferred student group', 'is_active' => true]);
        $originalLiaison = $this->user('frozen.liaison.original@example.test', ['industry_liaison']);
        $newGroupLiaison = $this->user('frozen.liaison.new@example.test', ['industry_liaison']);
        $originalLiaison->managedAcademicGroups()->sync([$originalGroup->id]);
        $newGroupLiaison->managedAcademicGroups()->sync([$newGroup->id]);
        $student = $this->user('frozen.student@example.test', ['student'], $originalGroup);
        $profile = StudentProfile::create([
            'user_id' => $student->id,
            'academic_group_id' => $originalGroup->id,
            'student_id' => 'ST-FROZEN',
        ]);
        $supervisor = $this->user('frozen.supervisor@example.test', ['supervisor'], $originalGroup);
        $proposal = $this->createProposal($student, $supervisor, 'approved', true);

        $student->update(['academic_group' => $newGroup->name, 'academic_group_id' => $newGroup->id]);
        $profile->update(['academic_group' => $newGroup->name, 'academic_group_id' => $newGroup->id]);

        Sanctum::actingAs($originalLiaison);
        $this->getJson('/api/academic-staff/approved-proposals')
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('proposals.0.id', $proposal->id);

        Sanctum::actingAs($newGroupLiaison);
        $this->getJson('/api/academic-staff/approved-proposals')
            ->assertOk()
            ->assertJsonPath('total', 0)
            ->assertJsonPath('proposals', []);
        $this->getJson("/api/industry-liaison/proposals/{$proposal->id}/files")->assertNotFound();
    }

    public function test_a_legacy_account_with_liaison_and_academic_roles_cannot_submit_academic_decisions(): void
    {
        $group = AcademicGroup::create(['name' => 'Mixed-role guard group', 'is_active' => true]);
        $mixedRoleUser = $this->user('mixed-role.liaison@example.test', ['industry_liaison', 'department_head'], $group);
        $student = $this->user('mixed-role.student@example.test', ['student'], $group);
        $supervisor = $this->user('mixed-role.supervisor@example.test', ['supervisor'], $group);
        $proposal = $this->createProposal($student, $supervisor, 'supervisor_approved', false);
        Sanctum::actingAs($mixedRoleUser);

        $this->postJson("/api/proposals/{$proposal->id}/department-review", [
            'decision' => 'approved',
            'comments' => 'This liaison role must never make an academic decision.',
        ])->assertForbidden();
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id, 'status' => 'supervisor_approved']);
        $this->assertDatabaseMissing('proposal_approvals', [
            'proposal_id' => $proposal->id,
            'reviewer_id' => $mixedRoleUser->id,
            'stage' => 'department_head',
        ]);
    }

    public function test_another_liaison_cannot_read_or_write_unmanaged_or_unreferred_cases(): void
    {
        [$liaison, , $student, $supervisor] = $this->managedFixture('scope');
        $proposal = $this->createProposal($student, $supervisor, 'approved', true);
        $otherLiaison = $this->user('tracking.other-liaison@example.test', ['industry_liaison']);
        Sanctum::actingAs($otherLiaison);

        $this->postJson("/api/industry-liaison/proposals/{$proposal->id}/tracking-events", [
            'event_type' => 'status',
            'administrative_status' => 'in_progress',
            'occurred_at' => now()->toDateTimeString(),
        ])->assertNotFound();
        $this->assertSame(1, $proposal->industryEvents()->count());

        Sanctum::actingAs($liaison);
        $this->postJson("/api/industry-liaison/proposals/{$proposal->id}/tracking-events", [
            'event_type' => 'final_result',
            'result_status' => 'successful',
            'occurred_at' => now()->toDateTimeString(),
        ])->assertUnprocessable();
    }

    public function test_final_department_head_approval_creates_a_referral_without_changing_academic_decision(): void
    {
        [, $group, $student, $supervisor, $head] = $this->managedFixture('approval');
        $proposal = $this->createProposal($student, $supervisor, 'supervisor_approved', false);
        Sanctum::actingAs($head);

        $this->postJson("/api/proposals/{$proposal->id}/department-review", [
            'decision' => 'approved',
            'comments' => 'Academic approval remains unchanged.',
        ])->assertOk();

        $this->assertDatabaseHas('proposals', ['id' => $proposal->id, 'status' => 'approved']);
        $this->assertDatabaseHas('proposal_approvals', [
            'proposal_id' => $proposal->id,
            'stage' => 'department_head',
            'decision' => 'approved',
            'comments' => 'Academic approval remains unchanged.',
        ]);
        $this->assertDatabaseHas('proposal_industry_events', [
            'proposal_id' => $proposal->id,
            'event_type' => 'referral',
            'actor_id' => $head->id,
            'administrative_status' => 'referred',
        ]);
        $this->assertSame('approval tracking group', $group->name);
    }

    private function managedFixture(string $suffix): array
    {
        $group = AcademicGroup::create(['name' => "{$suffix} tracking group", 'is_active' => true]);
        $liaison = $this->user("tracking.{$suffix}.liaison@example.test", ['industry_liaison']);
        $liaison->managedAcademicGroups()->sync([$group->id]);
        $student = $this->user("tracking.{$suffix}.student@example.test", ['student'], $group);
        StudentProfile::create([
            'user_id' => $student->id,
            'academic_group' => $group->name,
            'academic_group_id' => $group->id,
            'student_id' => "ST-{$suffix}",
            'mobile' => '09120000000',
            'landline' => '02112345678',
            'postal_address' => 'Private residential address',
        ]);
        $supervisor = $this->user("tracking.{$suffix}.supervisor@example.test", ['supervisor'], $group);
        $head = $this->user("tracking.{$suffix}.head@example.test", ['department_head'], $group);

        return [$liaison, $group, $student, $supervisor, $head];
    }

    private function user(string $email, array $roles, ?AcademicGroup $group = null): User
    {
        return User::create([
            'name' => 'Tracking Test '.implode('-', $roles),
            'email' => $email,
            'password' => Hash::make('test-only-password'),
            'role' => $roles[0],
            'roles' => $roles,
            'academic_group_id' => $group?->id,
            'academic_group' => $group?->name,
            'is_active' => true,
        ]);
    }

    private function createProposal(User $student, User $supervisor, string $status, bool $referred): Proposal
    {
        $proposal = Proposal::create([
            'student_id' => $student->id,
            'supervisor_id' => $supervisor->id,
            'academic_group_id' => $student->academic_group_id,
            'title' => 'Industry administration proposal',
            'project_description' => 'Full scientific project description for readonly detail testing.',
            'methodology' => 'A documented methodology.',
            'status' => $status,
            'submitted_at' => now(),
            'approved_at' => $status === 'approved' ? now() : null,
        ]);
        if ($referred) {
            $proposal->industryEvents()->create([
                'event_type' => 'referral',
                'title' => 'ارجاع به ارتباط با صنعت',
                'description' => 'Referral fixture.',
                'occurred_at' => $proposal->approved_at ?: now(),
                'administrative_status' => 'referred',
            ]);
        }

        return $proposal;
    }
}

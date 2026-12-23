<?php

namespace Tests\Feature;

use App\Models\AcademicGroup;
use App\Models\Proposal;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminReportAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    private AcademicGroup $group;
    private AcademicGroup $otherGroup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->group = AcademicGroup::query()->findOrFail(1);
        $this->otherGroup = AcademicGroup::query()->create(['name' => 'فناوری اطلاعات', 'is_active' => true]);
    }

    public function test_reports_aggregate_every_workflow_status_and_real_review_and_liaison_actions(): void
    {
        $admin = $this->user('analytics.admin@example.test', ['admin']);
        $student = $this->user('analytics.student@example.test', ['student']);
        $supervisor = $this->user('analytics.supervisor@example.test', ['supervisor']);
        $head = $this->user('analytics.head@example.test', ['department_head']);
        $liaison = $this->user('analytics.liaison@example.test', ['industry_liaison']);
        $proposal = $this->proposal($student, 'approved', $this->group, 'پروژه تحلیل داده');
        $proposal->approvals()->createMany([
            [
                'reviewer_id' => $supervisor->id,
                'stage' => 'supervisor',
                'decision' => 'approved',
                'reviewed_at' => now()->subDays(2),
            ],
            [
                'reviewer_id' => $head->id,
                'stage' => 'department_head',
                'decision' => 'approved',
                'reviewed_at' => now()->subDay(),
            ],
        ]);
        $this->event($proposal, $liaison, 'follow_up', 'تماس با شرکت', now()->subDay());
        $this->event($proposal, $liaison, 'status', 'در انتظار پاسخ', now());

        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/reports?group_id='.$this->group->id)
            ->assertOk()
            ->assertJsonPath('stats.proposals', 1)
            ->assertJsonPath('stats.approved_proposals', 1)
            ->assertJsonPath('stats.review_actions', 2)
            ->assertJsonPath('stats.approved_reviews', 2)
            ->assertJsonPath('stats.liaison_actions', 2)
            ->assertJsonPath('stats.liaison_follow_ups', 1)
            ->assertJsonPath('proposal_statuses.draft', 0)
            ->assertJsonPath('proposal_statuses.submitted', 0)
            ->assertJsonPath('proposal_statuses.supervisor_review', 0)
            ->assertJsonPath('proposal_statuses.revision_requested', 0)
            ->assertJsonPath('proposal_statuses.supervisor_approved', 0)
            ->assertJsonPath('proposal_statuses.department_review', 0)
            ->assertJsonPath('proposal_statuses.approved', 1)
            ->assertJsonPath('proposal_statuses.rejected', 0)
            ->assertJsonPath('reviewer_performance.0.actions', 1)
            ->assertJsonPath('liaison_performance.0.follow_ups', 1)
            ->assertJsonPath('group_breakdown.0.proposals', 1)
            ->assertJsonPath('group_breakdown.0.review_actions', 2)
            ->assertJsonPath('group_breakdown.0.liaison_follow_ups', 1);

        $csv = $this->get('/api/admin/reports/export?group_id='.$this->group->id)->assertOk()->streamedContent();
        $this->assertStringContainsString('اقدام بررسی', $csv);
        $this->assertStringContainsString('اقدام ارتباط با صنعت', $csv);
        $this->assertStringContainsString($supervisor->name, $csv);
        $this->assertStringContainsString($liaison->name, $csv);
    }

    public function test_status_group_date_user_and_search_filters_compose_and_filter_real_action_metrics(): void
    {
        $admin = $this->user('filters.admin@example.test', ['admin']);
        $student = $this->user('filters.student@example.test', ['student']);
        $liaison = $this->user('filters.liaison@example.test', ['industry_liaison']);
        $included = $this->proposal($student, 'approved', $this->group, 'پروپوزال پیگیری ویژه');
        $excludedStatus = $this->proposal($student, 'submitted', $this->group, 'پروپوزال دیگر');
        $excludedGroup = $this->proposal($student, 'approved', $this->otherGroup, 'پروپوزال خارج گروه');
        $this->event($included, $liaison, 'follow_up', 'پیگیری تلفنی ویژه', now()->subDay());
        $this->event($excludedStatus, $liaison, 'follow_up', 'پیگیری دوم', now()->subDay());
        $this->event($excludedGroup, $liaison, 'follow_up', 'پیگیری خارج گروه', now()->subDay());

        $query = http_build_query([
            'status' => 'approved',
            'group_id' => $this->group->id,
            'from' => now()->subDays(3)->toDateString(),
            'to' => now()->toDateString(),
            'user_id' => $liaison->id,
            'q' => 'ویژه',
        ]);
        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/reports?'.$query)
            ->assertOk()
            ->assertJsonPath('stats.proposals', 1)
            ->assertJsonPath('proposal_statuses.approved', 1)
            ->assertJsonPath('stats.liaison_follow_ups', 1)
            ->assertJsonPath('liaison_performance.0.user_id', $liaison->id)
            ->assertJsonPath('liaison_performance.0.follow_ups', 1);

        $export = $this->get('/api/admin/reports/export?'.$query)->assertOk()->streamedContent();
        $this->assertStringContainsString($included->tracking_code, $export);
        $this->assertStringContainsString('پروپوزال پیگیری ویژه', $export);
        $this->assertStringContainsString('پیگیری تلفنی ویژه', $export);
        $this->assertStringNotContainsString($excludedStatus->tracking_code, $export);
        $this->assertStringNotContainsString($excludedGroup->tracking_code, $export);
    }

    public function test_reviewer_user_filter_uses_approval_history_not_proposal_assignment_counts(): void
    {
        $admin = $this->user('review.admin@example.test', ['admin']);
        $student = $this->user('review.student@example.test', ['student']);
        $supervisor = $this->user('review.supervisor@example.test', ['supervisor']);
        $notReviewer = $this->user('review.other@example.test', ['supervisor']);
        $proposal = $this->proposal($student, 'approved', $this->group, 'Reviewed proposal');
        $proposal->approvals()->create([
            'reviewer_id' => $supervisor->id,
            'stage' => 'supervisor',
            'decision' => 'revision_requested',
            'reviewed_at' => now()->subHours(6),
        ]);

        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/reports?user_id='.$supervisor->id.'&status=approved')
            ->assertOk()
            ->assertJsonPath('stats.proposals', 1)
            ->assertJsonPath('stats.review_actions', 1)
            ->assertJsonPath('stats.revision_requests', 1)
            ->assertJsonPath('reviewer_performance.0.user_id', $supervisor->id)
            ->assertJsonPath('reviewer_performance.0.revision_requested', 1);

        $this->getJson('/api/admin/reports?user_id='.$notReviewer->id.'&status=approved')
            ->assertOk()
            ->assertJsonPath('stats.proposals', 0)
            ->assertJsonPath('stats.review_actions', 0);
    }

    public function test_each_real_workflow_status_is_counted_from_database_records(): void
    {
        $admin = $this->user('workflow.admin@example.test', ['admin']);
        $student = $this->user('workflow.student@example.test', ['student']);
        $statuses = [
            'draft', 'submitted', 'supervisor_review', 'revision_requested',
            'supervisor_approved', 'department_review', 'approved', 'rejected',
        ];
        foreach ($statuses as $status) {
            $this->proposal($student, $status, $this->group, 'پروپوزال '.$status);
        }

        Sanctum::actingAs($admin);
        $response = $this->getJson('/api/admin/reports?group_id='.$this->group->id)
            ->assertOk()
            ->assertJsonPath('stats.proposals', count($statuses))
            ->assertJsonPath('stats.pending_proposals', 5)
            ->assertJsonPath('stats.approved_proposals', 1)
            ->assertJsonPath('stats.rejected_proposals', 1);

        foreach ($statuses as $status) {
            $response->assertJsonPath('proposal_statuses.'.$status, 1);
        }
    }

    public function test_reports_and_exports_remain_admin_only_and_validate_filter_values(): void
    {
        $admin = $this->user('access.admin@example.test', ['admin']);
        $supervisor = $this->user('access.supervisor@example.test', ['supervisor']);
        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/reports?status=unknown')->assertUnprocessable();
        $this->getJson('/api/admin/reports?to=2026-01-01&from=2026-02-01')->assertUnprocessable();

        Sanctum::actingAs($supervisor);
        $this->getJson('/api/admin/reports')->assertForbidden();
        $this->get('/api/admin/reports/export')->assertForbidden();
    }

    private function user(string $email, array $roles): User
    {
        return User::create([
            'name' => ucfirst(strstr($email, '@', true)),
            'email' => $email,
            'password' => Hash::make('test-password-only'),
            'role' => $roles[0],
            'roles' => $roles,
            'academic_group' => in_array('industry_liaison', $roles, true) ? null : $this->group->name,
            'academic_group_id' => in_array('industry_liaison', $roles, true) ? null : $this->group->id,
            'is_active' => true,
        ]);
    }

    private function proposal(User $student, string $status, AcademicGroup $group, string $title): Proposal
    {
        return Proposal::create([
            'student_id' => $student->id,
            'academic_group_id' => $group->id,
            'title' => $title,
            'project_description' => 'شرح واقعی برای آزمون گزارش.',
            'methodology' => 'روش آزمون.',
            'status' => $status,
            'submitted_at' => now()->subDays(3),
            'approved_at' => $status === 'approved' ? now()->subDay() : null,
            'created_at' => now()->subDays(2),
            'updated_at' => now()->subDay(),
        ]);
    }

    private function event(Proposal $proposal, User $liaison, string $type, string $title, $occurredAt): void
    {
        $proposal->industryEvents()->create([
            'actor_id' => $liaison->id,
            'actor_name' => $liaison->name,
            'actor_role' => 'industry_liaison',
            'event_type' => $type,
            'action_type' => $type === 'follow_up' ? 'phone' : null,
            'title' => $title,
            'description' => 'شرح اقدام ثبت‌شده برای گزارش.',
            'occurred_at' => $occurredAt,
        ]);
    }
}

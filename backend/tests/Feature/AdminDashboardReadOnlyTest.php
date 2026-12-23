<?php

namespace Tests\Feature;

use App\Models\AcademicGroup;
use App\Models\ActivityLog;
use App\Models\Proposal;
use App\Models\ProposalApproval;
use App\Models\ProposalFile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminDashboardReadOnlyTest extends TestCase
{
    use RefreshDatabase;

    private AcademicGroup $group;

    protected function setUp(): void
    {
        parent::setUp();
        $this->group = AcademicGroup::query()->findOrFail(1);
    }

    public function test_dashboard_overview_counts_real_users_proposals_and_groups(): void
    {
        $admin = $this->user('overview.admin@example.test', ['admin']);
        $student = $this->user('overview.student@example.test', ['student']);
        $this->user('overview.inactive@example.test', ['student'], false);
        $this->proposal($student, 'submitted');
        $this->proposal($student, 'approved');
        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/overview')
            ->assertOk()
            ->assertJsonPath('stats.users', 3)
            ->assertJsonPath('stats.active_users', 2)
            ->assertJsonPath('stats.inactive_users', 1)
            ->assertJsonPath('stats.proposals', 2)
            ->assertJsonPath('stats.pending_proposals', 1)
            ->assertJsonPath('stats.approved_proposals', 1)
            ->assertJsonPath('stats.groups', 1)
            ->assertJsonPath('stats.active_groups', 1);
    }

    public function test_admin_can_filter_and_open_proposals_without_changing_academic_decisions(): void
    {
        $admin = $this->user('proposals.admin@example.test', ['admin']);
        $student = $this->user('proposals.student@example.test', ['student']);
        $proposal = $this->proposal($student, 'approved', 'Approved record to inspect');
        $proposal->approvals()->create([
            'reviewer_id' => $this->user('reviewer@example.test', ['department_head'])->id,
            'stage' => 'department_head',
            'decision' => 'approved',
            'comments' => 'تصمیم نهایی باید بدون تغییر بماند.',
            'reviewed_at' => now()->subDay(),
        ]);
        DB::table('proposal_industry_events')->insert([
            'proposal_id' => $proposal->id,
            'actor_id' => $admin->id,
            'actor_name' => $admin->name,
            'actor_role' => 'admin',
            'event_type' => 'follow_up',
            'title' => 'یادداشت پیگیری',
            'description' => 'رویداد دائمی اداری',
            'occurred_at' => now(),
            'created_at' => now(),
        ]);
        ActivityLog::create([
            'actor_id' => $admin->id,
            'action' => 'proposal.note',
            'description' => 'ردیف حسابرسی مرتبط',
            'target_type' => 'proposal',
            'target_id' => $proposal->id,
            'target_label' => $proposal->title,
            'metadata' => ['source' => 'test'],
        ]);
        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/proposals?status=approved&group_id='.$this->group->id.'&q=Approved')
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('proposals.0.tracking_code', $proposal->tracking_code)
            ->assertJsonPath('proposals.0.student.name', $student->name)
            ->assertJsonPath('proposals.0.academic_group', $this->group->name);

        $this->getJson('/api/admin/proposals/'.$proposal->id)
            ->assertOk()
            ->assertJsonPath('proposal.project_description', $proposal->project_description)
            ->assertJsonPath('proposal.approvals.0.decision', 'approved')
            ->assertJsonPath('proposal.approvals.0.comments', 'تصمیم نهایی باید بدون تغییر بماند.')
            ->assertJsonPath('proposal.industry_events.0.title', 'یادداشت پیگیری')
            ->assertJsonPath('activity.0.metadata.source', 'test');

        $this->assertSame('approved', $proposal->fresh()->status);
        $this->assertDatabaseHas('proposal_approvals', ['proposal_id' => $proposal->id, 'decision' => 'approved']);
    }

    public function test_admin_file_download_is_scoped_to_the_requested_proposal_and_non_admins_are_denied(): void
    {
        Storage::fake(config('filesystems.default'));
        $admin = $this->user('file.admin@example.test', ['admin']);
        $student = $this->user('file.student@example.test', ['student']);
        $proposal = $this->proposal($student);
        $otherProposal = $this->proposal($student, 'draft', 'Other proposal');
        $file = $proposal->files()->create([
            'uploaded_by' => $student->id,
            'original_name' => 'report.pdf',
            'stored_name' => 'private-report.pdf',
            'file_path' => 'proposals/'.$proposal->id.'/private-report.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 7,
            'file_type' => 'proposal_document',
        ]);
        Storage::disk(config('filesystems.default'))->put($file->file_path, 'pdfdata');
        Sanctum::actingAs($admin);

        $this->get('/api/admin/proposals/'.$proposal->id.'/files/'.$file->id.'/download')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->getJson('/api/admin/proposals/'.$otherProposal->id.'/files/'.$file->id.'/download')->assertNotFound();

        Sanctum::actingAs($student);
        $this->getJson('/api/admin/proposals')->assertForbidden();
        $this->getJson('/api/admin/proposals/'.$proposal->id)->assertForbidden();
        $this->get('/api/admin/proposals/'.$proposal->id.'/files/'.$file->id.'/download')->assertForbidden();
    }

    public function test_group_overview_exposes_real_assigned_liaisons_and_activity_filters_are_applied(): void
    {
        $admin = $this->user('group.admin@example.test', ['admin']);
        $liaison = $this->user('group.liaison@example.test', ['industry_liaison']);
        $liaison->managedAcademicGroups()->sync([$this->group->id]);
        ActivityLog::create([
            'actor_id' => $admin->id,
            'action' => 'group.created',
            'description' => 'فعالیت انتخابی',
            'target_type' => 'academic_group',
            'target_id' => $this->group->id,
            'target_label' => $this->group->name,
        ]);
        ActivityLog::create([
            'actor_id' => $admin->id,
            'action' => 'user.updated',
            'description' => 'فعالیت دیگر',
            'target_type' => 'user',
            'target_id' => $liaison->id,
        ]);
        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/groups')
            ->assertOk()
            ->assertJsonPath('groups.0.industry_liaisons.0.id', $liaison->id)
            ->assertJsonPath('groups.0.industry_liaisons.0.name', $liaison->name);
        $this->getJson('/api/admin/activity?action=group.created')
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonPath('activities.0.action', 'group.created');
    }

    public function test_filtered_csv_export_contains_real_proposals_and_settings_are_persisted_and_audited(): void
    {
        $admin = $this->user('settings.admin@example.test', ['admin']);
        $student = $this->user('settings.student@example.test', ['student']);
        $proposal = $this->proposal($student, 'submitted', 'CSV report proposal');
        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/reports?status=submitted&group_id='.$this->group->id)
            ->assertOk()
            ->assertJsonPath('stats.proposals', 1)
            ->assertJsonPath('stats.pending_proposals', 1)
            ->assertJsonPath('proposal_statuses.submitted', 1);
        $response = $this->get('/api/admin/reports/export?status=submitted&group_id='.$this->group->id);
        $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString($proposal->tracking_code, $response->streamedContent());
        $this->assertStringContainsString('CSV report proposal', $response->streamedContent());

        $this->getJson('/api/admin/settings')->assertOk()->assertJsonPath('settings.site_name', config('app.name'));
        $this->putJson('/api/admin/settings', [
            'site_name' => 'سامانه پروژه‌ها',
            'support_email' => 'HELP@EXAMPLE.EDU',
            'support_phone' => '+98 21 0000',
            'public_notice' => 'اطلاعیه عمومی',
        ])->assertOk()
            ->assertJsonPath('settings.site_name', 'سامانه پروژه‌ها')
            ->assertJsonPath('settings.support_email', 'help@example.edu');
        $this->assertDatabaseHas('system_settings', ['setting_key' => 'site_name', 'value' => 'سامانه پروژه‌ها']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'settings.updated', 'actor_id' => $admin->id]);
        $this->putJson('/api/admin/settings', ['site_name' => 'x', 'support_email' => 'invalid'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['site_name', 'support_email']);

        Sanctum::actingAs($student);
        $this->getJson('/api/admin/reports/export')->assertForbidden();
        $this->getJson('/api/admin/settings')->assertForbidden();
        $this->putJson('/api/admin/settings', [])->assertForbidden();
    }

    public function test_admin_lists_sort_whitelisted_columns_before_server_side_pagination(): void
    {
        $admin = $this->user('sort.admin@example.test', ['admin']);
        $student = $this->user('sort.student@example.test', ['student']);
        for ($index = 1; $index <= 6; $index++) {
            $this->proposal($student, 'submitted', sprintf('Project %02d', 7 - $index));
            $this->user(sprintf('sort.user.%02d@example.test', 7 - $index), ['student']);
        }
        Sanctum::actingAs($admin);

        $this->getJson('/api/admin/proposals?sort_by=title&sort_direction=asc&status=submitted&page=2&per_page=5')
            ->assertOk()
            ->assertJsonPath('pagination.current_page', 2)
            ->assertJsonPath('pagination.total', 6)
            ->assertJsonPath('proposals.0.title', 'Project 06');

        $this->getJson('/api/admin/users?role=student&sort_by=email&sort_direction=desc&page=2&per_page=5')
            ->assertOk()
            ->assertJsonPath('pagination.current_page', 2)
            ->assertJsonPath('pagination.total', 7)
            ->assertJsonPath('users.0.email', 'sort.user.01@example.test');

        $this->getJson('/api/admin/users?sort_by=password&sort_direction=desc')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['sort_by']);
    }

    private function user(string $email, array $roles, bool $active = true): User
    {
        return User::create([
            'name' => ucfirst(strstr($email, '@', true)),
            'email' => $email,
            'password' => Hash::make('test-password-only'),
            'role' => $roles[0],
            'roles' => $roles,
            'academic_group' => in_array('industry_liaison', $roles, true) ? null : $this->group->name,
            'academic_group_id' => in_array('industry_liaison', $roles, true) ? null : $this->group->id,
            'is_active' => $active,
        ]);
    }

    private function proposal(User $student, string $status = 'draft', string $title = 'Dashboard proposal'): Proposal
    {
        return Proposal::create([
            'student_id' => $student->id,
            'academic_group_id' => $this->group->id,
            'title' => $title,
            'project_description' => 'Project description for dashboard testing.',
            'methodology' => 'Testing methodology.',
            'status' => $status,
            'submitted_at' => $status === 'draft' ? null : now(),
            'approved_at' => $status === 'approved' ? now() : null,
        ]);
    }
}

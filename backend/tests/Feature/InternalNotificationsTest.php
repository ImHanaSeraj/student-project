<?php

namespace Tests\Feature;

use App\Models\AcademicGroup;
use App\Models\InternalNotification;
use App\Models\Proposal;
use App\Models\StudentProfile;
use App\Models\User;
use App\Support\InternalNotificationWriter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class InternalNotificationsTest extends TestCase
{
    use RefreshDatabase;

    public function test_inbox_and_read_receipt_are_scoped_to_the_authenticated_owner(): void
    {
        $group = $this->group();
        $owner = $this->user('notification.owner@example.test', ['student'], $group);
        $other = $this->user('notification.other@example.test', ['student'], $group);
        $owned = $this->notification($owner, 'owned');
        $private = $this->notification($other, 'other');
        Sanctum::actingAs($owner);

        $this->getJson('/api/notifications')->assertOk()
            ->assertJsonPath('unread_count', 1)
            ->assertJsonCount(1, 'notifications')
            ->assertJsonPath('notifications.0.id', $owned->id);
        $this->postJson('/api/notifications/'.$owned->id.'/read')->assertOk();
        $this->postJson('/api/notifications/'.$private->id.'/read')->assertNotFound();
        $this->assertNotNull($owned->fresh()->read_at);
        $this->assertNull($private->fresh()->read_at);
        $this->postJson('/api/notifications/'.$owned->id.'/read')->assertOk();
        $this->assertDatabaseCount('internal_notifications', 2);
    }

    public function test_notification_inbox_returns_json_401_for_missing_and_invalid_tokens_without_json_accept_header(): void
    {
        $this->get('/api/notifications', ['Accept' => 'text/html'])
            ->assertUnauthorized()
            ->assertHeader('content-type', 'application/json')
            ->assertJsonPath('message', 'Unauthenticated.');

        $this->app['auth']->forgetGuards();
        $this->withToken('not-a-real-sanctum-token')
            ->get('/api/notifications', ['Accept' => 'text/html'])
            ->assertUnauthorized()
            ->assertHeader('content-type', 'application/json')
            ->assertJsonPath('message', 'Unauthenticated.');
    }

    public function test_valid_token_receives_the_json_notification_inbox_without_json_accept_header(): void
    {
        $owner = $this->user('notification.no-accept.owner@example.test', ['student']);
        $notice = $this->notification($owner, 'no-accept-valid-token');
        $token = $owner->createToken('notification-no-accept-test')->plainTextToken;

        $this->withToken($token)
            ->get('/api/notifications', ['Accept' => 'text/html'])
            ->assertOk()
            ->assertHeader('content-type', 'application/json')
            ->assertJsonPath('unread_count', 1)
            ->assertJsonPath('notifications.0.id', $notice->id);
    }

    public function test_marking_a_notification_read_requires_authentication_and_does_not_mutate_it(): void
    {
        $owner = $this->user('notification.no-auth-read.owner@example.test', ['student']);
        $notice = $this->notification($owner, 'no-auth-read');

        $this->post('/api/notifications/'.$notice->id.'/read', [], ['Accept' => 'text/html'])
            ->assertUnauthorized()
            ->assertHeader('content-type', 'application/json')
            ->assertJsonPath('message', 'Unauthenticated.');

        $this->assertNull($notice->fresh()->read_at);
    }

    public function test_root_web_page_keeps_its_normal_html_response(): void
    {
        $this->get('/', ['Accept' => 'text/html'])
            ->assertOk()
            ->assertHeader('content-type', 'text/html; charset=UTF-8');
    }

    public function test_successful_proposal_submission_confirms_for_student_and_refers_to_assigned_supervisor(): void
    {
        $group = $this->group();
        $student = $this->student('notification.submission.student@example.test', $group);
        $supervisor = $this->user('notification.submission.supervisor@example.test', ['supervisor'], $group);
        Sanctum::actingAs($student);

        $response = $this->withHeader('Idempotency-Key', '81e9f60d-3c56-4f28-898b-f20223cd544a')
            ->postJson('/api/proposals', $this->submissionPayload($supervisor->id))->assertCreated();
        $proposalId = $response->json('proposal.id');

        $this->assertDatabaseHas('internal_notifications', [
            'recipient_id' => $student->id,
            'type' => 'proposal_registered',
            'proposal_id' => $proposalId,
        ]);
        $this->assertDatabaseHas('internal_notifications', [
            'recipient_id' => $supervisor->id,
            'type' => 'proposal_referred_supervisor',
            'proposal_id' => $proposalId,
        ]);
    }

    public function test_admin_activity_notifies_only_other_active_admins_and_read_state_is_persistent(): void
    {
        $group = $this->group('گروه اعلان مدیر');
        $actor = $this->user('notification.admin.actor@example.test', ['admin'], $group);
        $multiRoleAdmin = $this->user('notification.admin.multi@example.test', ['department_head', 'admin'], $group);
        $unrelatedHead = $this->user('notification.admin.head@example.test', ['department_head'], $group);
        $inactiveAdmin = $this->user('notification.admin.inactive@example.test', ['admin'], $group);
        $inactiveAdmin->update(['is_active' => false]);

        Sanctum::actingAs($actor);
        $this->postJson('/api/admin/groups', ['name' => 'گروه تازه برای اعلان مدیر'])->assertCreated();

        $this->assertDatabaseCount('internal_notifications', 1);
        $notification = InternalNotification::query()->firstOrFail();
        $this->assertSame($multiRoleAdmin->id, $notification->recipient_id);
        $this->assertSame('admin_activity', $notification->type);
        $this->assertNull($notification->proposal_id);
        $this->assertDatabaseMissing('internal_notifications', ['recipient_id' => $actor->id]);
        $this->assertDatabaseMissing('internal_notifications', ['recipient_id' => $unrelatedHead->id]);
        $this->assertDatabaseMissing('internal_notifications', ['recipient_id' => $inactiveAdmin->id]);

        Sanctum::actingAs($multiRoleAdmin);
        $this->getJson('/api/notifications')->assertOk()->assertJsonPath('unread_count', 1);
        $this->postJson('/api/notifications/'.$notification->id.'/read')->assertOk();
        $this->getJson('/api/notifications')->assertOk()->assertJsonPath('unread_count', 0);
        $this->assertNotNull($notification->fresh()->read_at);

        InternalNotificationWriter::send(
            $multiRoleAdmin,
            $notification->type,
            $notification->title,
            $notification->message,
            null,
            $notification->dedupe_key,
        );
        $this->assertDatabaseCount('internal_notifications', 1);
        $this->assertNotNull($notification->fresh()->read_at);
    }

    public function test_supervisor_revision_notification_names_the_stage_without_exposing_private_comments(): void
    {
        $group = $this->group();
        $student = $this->student('notification.revision.student@example.test', $group);
        $supervisor = $this->user('notification.revision.supervisor@example.test', ['supervisor'], $group);
        $proposal = $this->proposal($student, $supervisor, 'supervisor_review');
        Sanctum::actingAs($supervisor);
        $privateComment = 'Confidential reviewer-only note 7391';

        $this->postJson('/api/proposals/'.$proposal->id.'/supervisor-review', [
            'decision' => 'revision_requested',
            'comments' => $privateComment,
        ])->assertOk();

        $this->assertDatabaseHas('proposal_approvals', ['proposal_id' => $proposal->id, 'comments' => $privateComment]);
        $notification = InternalNotification::query()->where('recipient_id', $student->id)->firstOrFail();
        $this->assertSame('supervisor_decision', $notification->type);
        $this->assertStringContainsString('استاد راهنما', $notification->title);
        $this->assertStringContainsString('نیازمند اصلاح', $notification->message);
        $this->assertStringNotContainsString($privateComment, $notification->message);
        $this->assertSame($proposal->id, $notification->proposal_id);
    }

    public function test_failed_out_of_group_decision_does_not_create_notifications(): void
    {
        $group = $this->group();
        $otherGroup = $this->group('گروه آزمون دیگر');
        $student = $this->student('notification.failed.student@example.test', $group);
        $supervisor = $this->user('notification.failed.supervisor@example.test', ['supervisor'], $group);
        $wrongHead = $this->user('notification.failed.head@example.test', ['department_head'], $otherGroup);
        $proposal = $this->proposal($student, $supervisor, 'supervisor_approved');
        Sanctum::actingAs($wrongHead);

        $this->postJson('/api/proposals/'.$proposal->id.'/department-review', ['decision' => 'approved'])->assertForbidden();
        $this->assertDatabaseCount('internal_notifications', 0);
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id, 'status' => 'supervisor_approved']);
    }

    public function test_approved_referrals_are_sent_to_the_next_role_and_duplicate_keys_are_idempotent(): void
    {
        $group = $this->group();
        $student = $this->student('notification.referral.student@example.test', $group);
        $supervisor = $this->user('notification.referral.supervisor@example.test', ['supervisor'], $group);
        $head = $this->user('notification.referral.head@example.test', ['department_head'], $group);
        $liaison = $this->user('notification.referral.liaison@example.test', ['industry_liaison']);
        $liaison->managedAcademicGroups()->sync([$group->id]);
        $proposal = $this->proposal($student, $supervisor, 'supervisor_review');

        Sanctum::actingAs($supervisor);
        $this->postJson('/api/proposals/'.$proposal->id.'/supervisor-review', ['decision' => 'approved'])->assertOk();
        $this->assertDatabaseHas('internal_notifications', [
            'recipient_id' => $head->id,
            'type' => 'proposal_referred_department_head',
            'proposal_id' => $proposal->id,
        ]);
        $this->assertDatabaseHas('internal_notifications', [
            'recipient_id' => $student->id,
            'type' => 'supervisor_decision',
        ]);

        Sanctum::actingAs($head);
        $this->postJson('/api/proposals/'.$proposal->id.'/department-review', ['decision' => 'approved'])->assertOk();
        $this->assertDatabaseHas('internal_notifications', [
            'recipient_id' => $liaison->id,
            'type' => 'proposal_referred_industry_liaison',
            'proposal_id' => $proposal->id,
        ]);
        $this->assertDatabaseHas('internal_notifications', [
            'recipient_id' => $student->id,
            'type' => 'department_head_decision',
        ]);

        $notice = InternalNotification::query()->where('recipient_id', $student->id)->firstOrFail();
        InternalNotificationWriter::send($student, $notice->type, $notice->title, $notice->message, $proposal, $notice->dedupe_key);
        $this->assertSame(4, InternalNotification::query()->count());
    }

    private function notification(User $recipient, string $key): InternalNotification
    {
        return InternalNotification::query()->create([
            'recipient_id' => $recipient->id,
            'type' => 'test',
            'title' => 'اعلان آزمون',
            'message' => 'متن اعلان',
            'dedupe_key' => $key,
        ]);
    }

    private function group(string $name = 'گروه اعلان آزمون'): AcademicGroup
    {
        return AcademicGroup::query()->firstOrCreate(['name' => $name], ['is_active' => true]);
    }

    private function user(string $email, array $roles, ?AcademicGroup $group = null): User
    {
        return User::create([
            'name' => 'کاربر آزمون اعلان',
            'email' => $email,
            'password' => Hash::make('Notification-Test-Password-82!'),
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
            'student_id' => 'NTF-'.substr(md5($email), 0, 8),
            'semester_of_entry' => '1403-1',
            'field_of_study' => 'مهندسی نرم‌افزار',
            'specialization' => 'سامانه‌های اطلاعاتی',
            'degree_level' => 'bachelor',
            'education_system' => 'day',
            'admission_year' => 1403,
            'completed_credits' => 72,
            'postal_address' => 'نشانی آزمون',
            'landline' => '02112345678',
            'mobile' => '09121234567',
        ]);
        return $student;
    }

    private function submissionPayload(int $supervisorId): array
    {
        return [
            'supervisor_id' => $supervisorId,
            'title' => 'عنوان پروپوزال اعلان آزمون',
            'short_description' => 'شرح مختصر هدف آزمون',
            'objectives' => 'هدف‌های پروژه برای آزمون',
            'academic_semester' => 2,
            'academic_year' => 1405,
            'project_description' => implode("\n", [
                'این پروژه نیازهای کاربران سامانه را بررسی و مستند می‌کند.',
                'دامنه و روش گردآوری داده‌ها به‌صورت مرحله‌ای تعیین می‌شود.',
                'راهکار پیشنهادی با معیارهای فنی و آموزشی ارزیابی خواهد شد.',
                'نتیجه در قالب گزارش و نمونه اولیه قابل بررسی ارائه می‌شود.',
            ]),
            'methodology' => 'روش تحقیق و پیاده‌سازی',
            'start_date' => '2027-01-10',
            'expected_end_date' => '2027-06-10',
            'keywords' => ['سامانه', 'آزمون', 'پروپوزال'],
        ];
    }

    private function proposal(User $student, User $supervisor, string $status): Proposal
    {
        return Proposal::query()->create([
            'student_id' => $student->id,
            'supervisor_id' => $supervisor->id,
            'academic_group_id' => $student->academic_group_id,
            'academic_semester' => 2,
            'academic_year' => 1405,
            'title' => 'پروپوزال اعلان آزمون',
            'short_description' => 'شرح مختصر آزمون',
            'objectives' => 'هدف آزمون',
            'project_description' => 'شرح کامل و کافی برای آزمون پروپوزال.',
            'methodology' => 'روش آزمون',
            'status' => $status,
            'submitted_at' => now(),
        ]);
    }
}

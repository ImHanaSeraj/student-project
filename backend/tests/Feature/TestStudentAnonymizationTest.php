<?php

namespace Tests\Feature;

use App\Models\AcademicGroup;
use App\Models\Proposal;
use App\Models\ProposalApproval;
use App\Models\ProposalFile;
use App\Models\ProposalIndustryEvent;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\Messaging\RelationshipLifecycleService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class TestStudentAnonymizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_anonymization_revokes_access_hides_account_and_preserves_linked_project_history(): void
    {
        $group = AcademicGroup::query()->findOrFail(1);
        // Simulate the legacy database state before the anonymization migration has been applied.
        DB::table('blocked_account_emails')->delete();
        $admin = $this->user('anonymization.admin@example.test', 'Kept Admin', 'admin', $group);
        $admin->roles = ['admin', 'supervisor'];
        $admin->save();
        $adminBefore = $admin->only(['id', 'name', 'email', 'role', 'is_active', 'password']);
        $target = $this->user('student@test.com', 'Test Student', 'student', $group);
        $target->studentProfile()->create([
            'student_id' => 'TEST-STUDENT-001',
            'academic_group' => $group->name,
            'academic_group_id' => $group->id,
            'semester_of_entry' => 'پاییز',
            'field_of_study' => 'مهندسی نرم‌افزار',
            'mobile' => '09120000000',
            'postal_address' => 'آدرس آزمایشی',
        ]);
        $proposal = Proposal::create([
            'student_id' => $target->id,
            'supervisor_id' => $admin->id,
            'academic_group_id' => $group->id,
            'title' => 'پروپوزال آزمایشی حفظ‌شونده',
            'project_description' => 'شرح پرونده برای آزمون حفظ سوابق.',
            'methodology' => 'روش اجرایی آزمون.',
            'status' => 'approved',
        ]);
        $lifecycle = app(RelationshipLifecycleService::class);
        $relationship = $lifecycle->reconcileProposal($proposal)
            ->firstWhere('relationship_type', 'student_supervisor');
        $this->assertNotNull($relationship);

        $approval = ProposalApproval::create([
            'proposal_id' => $proposal->id,
            'reviewer_id' => $target->id,
            'stage' => 'supervisor',
            'decision' => 'approved',
            'comments' => 'Reviewed by Test Student (student@test.com).',
        ]);
        $file = ProposalFile::create([
            'proposal_id' => $proposal->id,
            'uploaded_by' => $target->id,
            'original_name' => 'student@test.com-proof.pdf',
            'stored_name' => 'opaque-proof.pdf',
            'file_path' => 'proposals/opaque-proof.pdf',
            'mime_type' => 'application/pdf',
            'file_size' => 123,
            'file_type' => 'attachment',
        ]);
        $event = ProposalIndustryEvent::query()->create([
            'proposal_id' => $proposal->id,
            'actor_id' => $target->id,
            'actor_name' => $target->name,
            'actor_role' => 'student',
            'event_type' => 'follow_up',
            'title' => 'تماس با Test Student',
            'description' => 'پیگیری پرونده student@test.com',
            'occurred_at' => now(),
        ]);
        $notificationId = DB::table('internal_notifications')->insertGetId([
            'recipient_id' => $target->id,
            'proposal_id' => $proposal->id,
            'type' => 'proposal_update',
            'title' => 'Test Student: وضعیت پروپوزال',
            'message' => 'پرونده student@test.com به‌روزرسانی شد.',
            'dedupe_key' => 'test-account-anonymize',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $activityId = DB::table('activity_logs')->insertGetId([
            'actor_id' => $target->id,
            'action' => 'user.login',
            'description' => 'Test Student (student@test.com) وارد شد.',
            'target_type' => 'user',
            'target_id' => $target->id,
            'target_label' => 'Test Student',
            'metadata' => json_encode(['email' => 'student@test.com', 'name' => 'Test Student', 'reason' => 'login'], JSON_THROW_ON_ERROR),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $target->createToken('active-test-token');
        DB::table('password_reset_tokens')->insert([
            'email' => 'student@test.com',
            'token' => 'test-reset-token',
            'created_at' => now(),
        ]);
        DB::table('sessions')->insert([
            'id' => 'test-student-session',
            'user_id' => $target->id,
            'payload' => 'test-session-payload',
            'last_activity' => now()->timestamp,
        ]);

        $migration = require database_path('migrations/2026_12_25_000000_anonymize_test_student_account.php');
        $migration->up();
        $migration->up(); // A rerun must leave the anonymized tombstone and its history unchanged.

        $anonymized = User::query()->findOrFail($target->id);
        $this->assertTrue($anonymized->is_anonymized);
        $this->assertFalse($anonymized->is_active);
        $this->assertSame('Anonymized Test Account', $anonymized->name);
        $this->assertNotSame('student@test.com', $anonymized->email);
        $this->assertStringEndsWith('@invalid.invalid', $anonymized->email);
        $this->assertSame(['student'], $anonymized->roleNames());
        $this->assertNotSame($target->password, $anonymized->password);
        $this->assertSame($adminBefore, $admin->fresh()->only(['id', 'name', 'email', 'role', 'is_active', 'password']));

        $this->assertDatabaseHas('student_profiles', [
            'user_id' => $target->id,
            'student_id' => null,
            'mobile' => null,
            'postal_address' => null,
            'academic_group_id' => $group->id,
        ]);
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id, 'student_id' => $target->id]);
        $this->assertDatabaseHas('relationship_instances', [
            'id' => $relationship->id,
            'proposal_id' => $proposal->id,
            'participant_low_id' => $relationship->participant_low_id,
            'participant_high_id' => $relationship->participant_high_id,
            'source_key' => $relationship->source_key,
            'ended_at' => null,
        ]);
        $this->assertSame($relationship->id, $lifecycle->reconcileProposal($proposal->fresh())
            ->firstWhere('relationship_type', 'student_supervisor')?->id);
        $this->assertDatabaseHas('proposal_approvals', ['id' => $approval->id, 'proposal_id' => $proposal->id]);
        $this->assertDatabaseHas('proposal_files', ['id' => $file->id, 'file_path' => 'proposals/opaque-proof.pdf']);
        $this->assertDatabaseHas('proposal_industry_events', ['id' => $event->id, 'proposal_id' => $proposal->id, 'actor_name' => 'Anonymized Test Account']);
        $this->assertDatabaseHas('internal_notifications', ['id' => $notificationId, 'recipient_id' => $target->id, 'proposal_id' => $proposal->id]);
        $this->assertDatabaseHas('activity_logs', ['id' => $activityId, 'actor_id' => $target->id, 'action' => 'user.login']);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $target->id, 'name' => 'active-test-token']);
        $this->assertDatabaseMissing('password_reset_tokens', ['email' => 'student@test.com']);
        $this->assertDatabaseMissing('sessions', ['id' => 'test-student-session']);
        $this->assertDatabaseHas('blocked_account_emails', [
            'email_hash' => hash('sha256', 'student@test.com'),
        ]);

        $this->assertDatabaseHas('activity_logs', ['id' => $activityId, 'target_label' => 'Anonymized Test Account']);
        $this->assertStringContainsString('Anonymized Test Account', (string) $approval->fresh()->comments);
        $this->assertStringNotContainsString('student@test.com', (string) $approval->fresh()->comments);
        $this->assertStringNotContainsString('Test Student', (string) $approval->fresh()->comments);
        $this->assertSame('Anonymized Test Account-proof.pdf', $file->fresh()->original_name);
        $this->assertStringNotContainsString('student@test.com', (string) $file->fresh()->original_name);
        $savedActivity = DB::table('activity_logs')->where('id', $activityId)->first();
        $this->assertSame('user.login', $savedActivity->action);
        $this->assertStringContainsString('Anonymized Test Account', (string) $savedActivity->description);
        $this->assertStringNotContainsString('student@test.com', (string) $savedActivity->description);
        $this->assertStringNotContainsString('student@test.com', (string) $savedActivity->metadata);
        $this->assertStringContainsString('Anonymized Test Account', (string) $event->fresh()->title);
        $this->assertStringNotContainsString('Test Student', (string) $event->fresh()->title);
        $this->assertStringNotContainsString('student@test.com', (string) $event->fresh()->description);
        $savedNotification = (string) DB::table('internal_notifications')->where('id', $notificationId)->value('message');
        $this->assertStringContainsString('Anonymized Test Account', $savedNotification);
        $this->assertStringNotContainsString('student@test.com', $savedNotification);

        $this->postJson('/api/login', ['email' => 'student@test.com', 'password' => 'the-test-password'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.email.0', 'The provided credentials are incorrect.');
        $this->postJson('/api/register', [
            'name' => 'Recreated Test Student',
            'email' => 'student@test.com',
            'password' => 'new-test-password',
            'password_confirmation' => 'new-test-password',
            'academic_group' => $group->name,
        ])->assertUnprocessable()->assertJsonValidationErrors('email');

        Sanctum::actingAs($admin->fresh());
        $this->getJson('/api/admin/users')
            ->assertOk()
            ->assertJsonPath('pagination.total', 1)
            ->assertJsonMissing(['email' => 'student@test.com'])
            ->assertJsonMissing(['name' => 'Test Student']);
        $this->getJson('/api/admin/reports')
            ->assertOk()
            ->assertJsonMissing(['id' => $target->id, 'email' => 'student@test.com']);
    }

    public function test_anonymization_migration_refuses_to_mutate_an_unrecognized_operational_account(): void
    {
        $group = AcademicGroup::query()->findOrFail(1);
        DB::table('blocked_account_emails')->delete();
        $account = $this->user('student@test.com', 'Operations Supervisor', 'supervisor', $group);
        $before = $account->only(['name', 'email', 'role', 'roles', 'is_active', 'password']);
        $migration = require database_path('migrations/2026_12_25_000000_anonymize_test_student_account.php');

        try {
            $migration->up();
            $this->fail('The migration must refuse an account that does not match its known test identity.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('manual review is required', $exception->getMessage());
        }

        $this->assertSame($before, $account->fresh()->only(['name', 'email', 'role', 'roles', 'is_active', 'password']));
        $this->assertDatabaseMissing('blocked_account_emails', [
            'email_hash' => hash('sha256', 'student@test.com'),
        ]);
    }

    public function test_seeders_do_not_recreate_the_removed_test_student_email(): void
    {
        $seeders = file_get_contents(database_path('seeders/DatabaseSeeder.php'))
            .file_get_contents(database_path('seeders/AdminUserSeeder.php'));
        $this->assertStringNotContainsString('student@test.com', strtolower($seeders));
    }

    private function user(string $email, string $name, string $role, AcademicGroup $group): User
    {
        return User::create([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make('the-test-password'),
            'role' => $role,
            'roles' => [$role],
            'academic_group' => $role === 'student' ? $group->name : null,
            'academic_group_id' => $role === 'student' ? $group->id : null,
            'is_active' => true,
        ]);
    }
}

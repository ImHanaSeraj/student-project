<?php

namespace Tests\Feature;

use App\Models\AcademicGroup;
use App\Models\ActivityLog;
use App\Models\Proposal;
use App\Models\ProposalApproval;
use App\Models\ProposalIndustryEvent;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OfficialProposalFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_submission_persists_official_fields_and_canonical_relationships_and_returns_tracking_code(): void
    {
        [$student, $supervisor, $group] = $this->participants('official-submit');
        Sanctum::actingAs($student);

        $response = $this->postProposal($this->payload($supervisor))
            ->assertCreated()
            ->assertJsonPath('proposal.academic_semester', 2)
            ->assertJsonPath('proposal.academic_year', 1405)
            ->assertJsonPath('proposal.academic_group_id', $group->id)
            ->assertJsonPath('proposal.student.name', $student->name)
            ->assertJsonPath('proposal.student.email', $student->email)
            ->assertJsonPath('proposal.supervisor.email', $supervisor->email)
            ->assertJsonPath('proposal.academic_group.name', $group->name)
            ->assertJsonPath('proposal.status', 'supervisor_review');

        $proposalId = $response->json('proposal.id');
        $trackingCode = $response->json('proposal.tracking_code');
        $this->assertMatchesRegularExpression('/^SP-[A-Z0-9]{12}$/', $trackingCode);
        $this->assertDatabaseHas('proposals', [
            'id' => $proposalId,
            'student_id' => $student->id,
            'supervisor_id' => $supervisor->id,
            'academic_group_id' => $group->id,
            'academic_semester' => 2,
            'academic_year' => 1405,
            'status' => 'supervisor_review',
            'tracking_code' => $trackingCode,
        ]);
        $this->assertNotNull(Proposal::findOrFail($proposalId)->submitted_at);
        $this->assertDatabaseCount('proposal_keywords', 3);
        $this->assertDatabaseHas('proposal_keywords', ['proposal_id' => $proposalId, 'keyword' => 'سامانه']);
        $this->assertDatabaseCount('proposal_approvals', 0);

        // The public route exposes only status metadata, never identity,
        // contact details, attachments, reviewer comments, or fake signatures.
        $this->getJson('/api/proposals/track/'.strtolower($trackingCode))
            ->assertOk()
            ->assertJsonPath('tracking.tracking_code', $trackingCode)
            ->assertJsonPath('tracking.status', 'in_review')
            ->assertJsonPath('tracking.status_label', 'در انتظار بررسی استاد راهنما')
            ->assertJsonMissingPath('tracking.student')
            ->assertJsonMissingPath('tracking.supervisor')
            ->assertJsonMissingPath('tracking.approvals')
            ->assertJsonMissingPath('tracking.signature');

        $this->getJson('/api/proposals/'.$proposalId)
            ->assertOk()
            ->assertJsonPath('proposal.short_description', 'خلاصه عنوان و اهداف پروژه')
            ->assertJsonPath('proposal.objectives', 'هدف اصلی و اهداف فرعی پروژه');
    }

    public function test_retry_with_same_key_and_payload_returns_original_proposal_without_duplicate_side_effects(): void
    {
        [$student, $supervisor] = $this->participants('official-idempotent-retry');
        Sanctum::actingAs($student);
        $key = 'cc7b46cc-3d72-4be0-a780-3d095b3020b5';
        $payload = $this->payload($supervisor);

        $first = $this->postProposal($payload, $key)->assertCreated();
        $second = $this->postProposal($payload, $key)
            ->assertOk()
            ->assertJsonPath('proposal.id', $first->json('proposal.id'))
            ->assertJsonMissingPath('proposal.submission_idempotency_key')
            ->assertJsonMissingPath('proposal.submission_payload_hash');

        $this->assertSame($first->json('proposal.id'), $second->json('proposal.id'));
        $this->assertDatabaseCount('proposals', 1);
        $this->assertDatabaseCount('proposal_keywords', 3);
        $this->assertDatabaseHas('proposals', [
            'id' => $first->json('proposal.id'),
            'submission_idempotency_key' => $key,
        ]);
        $this->assertDatabaseCount('internal_notifications', 2);
        $this->assertDatabaseCount('activity_logs', 1);
    }

    public function test_unique_database_constraint_rejects_duplicate_keys_as_a_concurrency_safety_net(): void
    {
        [$student, $supervisor] = $this->participants('official-idempotent-unique-index');
        Sanctum::actingAs($student);
        $this->postProposal($this->payload($supervisor), '73d5bfb1-a87c-49c3-a2b5-5c81b265e5df')
            ->assertCreated();

        $duplicate = Proposal::query()->firstOrFail()->replicate();
        $duplicate->tracking_code = null;

        $this->expectException(\Illuminate\Database\QueryException::class);
        $duplicate->save();
    }

    public function test_reusing_a_key_for_changed_payload_is_rejected_but_new_keys_create_independent_proposals(): void
    {
        [$student, $supervisor] = $this->participants('official-idempotent-independent');
        Sanctum::actingAs($student);
        $payload = $this->payload($supervisor);
        $key = '57218f01-c9b1-4ce5-a8cb-6deabca498f2';

        $first = $this->postProposal($payload, $key)->assertCreated();
        $this->postProposal(array_merge($payload, ['title' => 'درخواست متفاوت']), $key)
            ->assertConflict();

        $second = $this->postProposal($payload, 'a5dc2bf6-0cae-4868-a88d-8381d887ef58')
            ->assertCreated();

        $this->assertNotSame($first->json('proposal.id'), $second->json('proposal.id'));
        $this->assertDatabaseCount('proposals', 2);
    }

    public function test_idempotency_key_cannot_replay_another_students_proposal(): void
    {
        [$student, $supervisor, $group] = $this->participants('official-idempotent-owner');
        $otherStudent = $this->user('official-idempotent-other@example.test', ['student'], $group);
        $this->fillProfile($otherStudent, $group);
        $key = '903d63fd-3aa5-4848-bd8e-09fdde53fa64';

        Sanctum::actingAs($student);
        $this->postProposal($this->payload($supervisor), $key)->assertCreated();

        Sanctum::actingAs($otherStudent);
        $this->postProposal($this->payload($supervisor), $key)->assertConflict();
        $this->assertDatabaseCount('proposals', 1);
        $this->assertDatabaseHas('proposals', ['student_id' => $student->id]);
    }

    public function test_submission_requires_a_valid_idempotency_key(): void
    {
        [$student, $supervisor] = $this->participants('official-idempotency-header');
        Sanctum::actingAs($student);

        $this->postJson('/api/proposals', $this->payload($supervisor))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('idempotency_key');
        $this->assertDatabaseCount('proposals', 0);
    }

    public function test_submission_requires_four_to_thirty_two_estimated_description_lines_and_academic_term(): void
    {
        [$student, $supervisor] = $this->participants('official-validation');
        Sanctum::actingAs($student);

        $this->postProposal($this->payload($supervisor, [
            'project_description' => str_repeat('شرح پروژه با جزئیات کافی. ', 5),
        ]))->assertUnprocessable()->assertJsonValidationErrors('project_description');

        $this->postProposal($this->payload($supervisor, [
            'project_description' => str_repeat('شرح رسمی پروژه با جزئیات کافی برای بررسی دقیق. ', 90),
        ]))->assertUnprocessable()->assertJsonValidationErrors('project_description');

        $this->postProposal($this->payload($supervisor, [
            'academic_semester' => 3,
            'academic_year' => null,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['academic_semester', 'academic_year']);

        $this->assertDatabaseCount('proposals', 0);
    }

    public function test_submission_rejects_oversized_text_keyword_arrays_and_invalid_identifiers(): void
    {
        [$student, $supervisor] = $this->participants('official-bounds');
        Sanctum::actingAs($student);

        $oversizedValues = [
            'methodology' => str_repeat('m', 10001),
            'beneficiary_community' => str_repeat('c', 256),
            'required_facilities' => str_repeat('f', 5001),
            'additional_explanations' => str_repeat('a', 5001),
        ];
        foreach ($oversizedValues as $field => $value) {
            $this->postProposal($this->payload($supervisor, [$field => $value]))
                ->assertUnprocessable()
                ->assertJsonValidationErrors($field);
        }

        $this->postProposal($this->payload($supervisor, [
            'keywords' => array_map(fn (int $index) => 'keyword-'.$index, range(1, 9)),
        ]))->assertUnprocessable()->assertJsonValidationErrors('keywords');

        $this->postProposal($this->payload($supervisor, [
            'keywords' => 'not-an-array',
        ]))->assertUnprocessable()->assertJsonValidationErrors('keywords');

        $this->postProposal($this->payload($supervisor, [
            'supervisor_id' => ['not-an-id'],
        ]))->assertUnprocessable()->assertJsonValidationErrors('supervisor_id');

        $this->postProposal($this->payload($supervisor, [
            'supervisor_id' => 999999999,
        ]))->assertUnprocessable()->assertJsonValidationErrors('supervisor_id');

        $this->assertDatabaseCount('proposals', 0);
    }

    public function test_student_must_complete_official_profile_before_submission(): void
    {
        $group = $this->group();
        $student = $this->user('official-incomplete@example.test', ['student'], $group);
        StudentProfile::create([
            'user_id' => $student->id,
            'academic_group' => $group->name,
            'academic_group_id' => $group->id,
        ]);
        $supervisor = $this->user('official-incomplete-supervisor@example.test', ['supervisor'], $group);
        Sanctum::actingAs($student);

        $this->postProposal($this->payload($supervisor))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['student_id', 'field_of_study', 'mobile']);
        $this->assertDatabaseCount('proposals', 0);
    }

    public function test_student_with_complete_profile_cannot_select_a_supervisor_from_another_group(): void
    {
        // Keep this separate from the incomplete-profile request: Sanctum
        // retains the acting User instance, whose lazy-loaded studentProfile
        // relation is stale after an out-of-band updateOrCreate in one test.
        $group = $this->group();
        $student = $this->user('official-wrong-group-student@example.test', ['student'], $group);
        $this->fillProfile($student, $group);

        // Verify the test fixture contains every field checked by the backend
        // before the endpoint gets a chance to reject the selected supervisor.
        $this->assertDatabaseHas('student_profiles', [
            'user_id' => $student->id,
            'student_id' => 'ID-'.substr(md5($student->email), 0, 8),
            'academic_group_id' => $group->id,
            'semester_of_entry' => '1403-1',
            'field_of_study' => 'مهندسی نرم‌افزار',
            'specialization' => 'نرم‌افزار',
            'degree_level' => 'bachelor',
            'education_system' => 'day',
            'admission_year' => 1403,
            'postal_address' => 'نشانی پستی آزمون',
            'landline' => '02112345678',
            'mobile' => '09121234567',
        ]);

        $otherGroup = AcademicGroup::create(['name' => 'گروه آزمون دیگر', 'is_active' => true]);
        $wrongSupervisor = $this->user('official-wrong-group-supervisor@example.test', ['supervisor'], $otherGroup);
        Sanctum::actingAs($student);

        $this->postProposal($this->payload($wrongSupervisor))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('supervisor_id');
        $this->assertDatabaseCount('proposals', 0);
    }

    public function test_tracking_codes_are_unique_and_unknown_codes_do_not_disclose_records(): void
    {
        [$student, $supervisor, $group] = $this->participants('official-unique');
        $first = $this->proposal($student, $supervisor, $group);
        $secondStudent = $this->user('official-unique-second@example.test', ['student'], $group);
        $this->fillProfile($secondStudent, $group);
        $second = $this->proposal($secondStudent, $supervisor, $group);

        $this->assertNotSame($first->tracking_code, $second->tracking_code);
        $this->getJson('/api/proposals/track/not-a-real-code')->assertNotFound();
    }

    public function test_public_tracking_is_anonymous_and_exposes_only_allowlisted_workflow_and_history(): void
    {
        [$student, $supervisor, $group] = $this->participants('public-tracking');
        $proposal = $this->proposal($student, $supervisor, $group);
        $proposal->update(['status' => 'revision_requested', 'revision_stage' => 'department_head']);

        ProposalApproval::create([
            'proposal_id' => $proposal->id,
            'reviewer_id' => $supervisor->id,
            'stage' => 'supervisor',
            'decision' => 'approved',
            'comments' => 'SECRET reviewer comment',
            'reviewed_at' => now()->subDays(2),
        ]);
        ProposalApproval::create([
            'proposal_id' => $proposal->id,
            'reviewer_id' => $supervisor->id,
            'stage' => 'department_head',
            'decision' => 'revision_requested',
            'comments' => 'SECRET department review comment',
            'reviewed_at' => now()->subDay(),
        ]);
        ActivityLog::query()->forceCreate([
            'actor_id' => $student->id,
            'action' => 'proposal.submitted',
            'description' => 'SECRET activity description',
            'target_type' => 'proposal',
            'target_id' => $proposal->id,
            'target_label' => 'SECRET proposal title',
            'created_at' => now()->subDays(3),
            'updated_at' => now()->subDays(3),
        ]);
        ActivityLog::query()->forceCreate([
            'actor_id' => $student->id,
            'action' => 'proposal.resubmitted',
            'description' => 'SECRET resubmission detail',
            'target_type' => 'proposal',
            'target_id' => $proposal->id,
            'target_label' => 'SECRET proposal title',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        ProposalIndustryEvent::create([
            'proposal_id' => $proposal->id,
            'event_type' => 'follow_up',
            'title' => 'SECRET industry event title',
            'description' => 'SECRET liaison private note',
            'related_party' => 'SECRET contact person',
            'outcome' => 'SECRET outcome details',
            'occurred_at' => now()->addMinute(),
        ]);

        $this->getJson('/api/proposals/track/'.strtolower($proposal->tracking_code))
            ->assertOk()
            ->assertJsonStructure(['tracking' => ['tracking_code', 'status', 'status_label', 'current_stage', 'current_stage_label', 'is_final', 'workflow', 'history']])
            ->assertJsonPath('tracking.status', 'revision_required')
            ->assertJsonPath('tracking.current_stage', 'department_head')
            ->assertJsonPath('tracking.workflow.1.state', 'done')
            ->assertJsonPath('tracking.workflow.2.state', 'current')
            ->assertJsonPath('tracking.history.0.type', 'submission')
            ->assertJsonPath('tracking.history.1.type', 'review')
            ->assertJsonPath('tracking.history.2.type', 'review')
            ->assertJsonPath('tracking.history.3.type', 'resubmission')
            ->assertJsonMissingPath('tracking.title')
            ->assertJsonMissingPath('tracking.submitted_at')
            ->assertJsonMissingPath('tracking.academic_semester')
            ->assertJsonMissingPath('tracking.student')
            ->assertJsonMissingPath('tracking.approvals')
            ->assertJsonMissingPath('tracking.files')
            ->assertDontSee('SECRET');
    }

    public function test_invalid_tracking_code_has_the_same_public_not_found_response(): void
    {
        [$student, $supervisor, $group] = $this->participants('public-tracking-invalid');
        $proposal = $this->proposal($student, $supervisor, $group);

        $this->getJson('/api/proposals/track/not-a-code')
            ->assertNotFound()
            ->assertExactJson(['success' => false, 'message' => 'پروپوزالی با این کد رهگیری یافت نشد.']);
        $this->getJson('/api/proposals/track/SP-AAAAAAAAAAAA')
            ->assertNotFound()
            ->assertExactJson(['success' => false, 'message' => 'پروپوزالی با این کد رهگیری یافت نشد.']);
        $this->assertDatabaseHas('proposals', ['id' => $proposal->id]);
    }

    private function participants(string $prefix): array
    {
        $group = $this->group();
        $student = $this->user($prefix.'.student@example.test', ['student'], $group);
        $this->fillProfile($student, $group);
        $supervisor = $this->user($prefix.'.supervisor@example.test', ['supervisor'], $group);

        return [$student, $supervisor, $group];
    }

    private function group(): AcademicGroup
    {
        return AcademicGroup::firstOrCreate(
            ['name' => 'گروه فرم رسمی آزمون'],
            ['is_active' => true],
        );
    }

    private function postProposal(array $payload, ?string $key = null)
    {
        return $this->withHeader('Idempotency-Key', $key ?? (string) Str::uuid())
            ->postJson('/api/proposals', $payload);
    }

    private function user(string $email, array $roles, AcademicGroup $group): User
    {
        return User::create([
            'name' => 'کاربر آزمون',
            'email' => $email,
            'password' => Hash::make('Official-Form-Password-83!'),
            'role' => $roles[0],
            'roles' => $roles,
            'academic_group' => $group->name,
            'academic_group_id' => $group->id,
            'is_active' => true,
        ]);
    }

    private function fillProfile(User $student, AcademicGroup $group): void
    {
        StudentProfile::updateOrCreate(['user_id' => $student->id], [
            'student_id' => 'ID-'.substr(md5($student->email), 0, 8),
            'academic_group' => $group->name,
            'academic_group_id' => $group->id,
            'semester_of_entry' => '1403-1',
            'field_of_study' => 'مهندسی نرم‌افزار',
            'specialization' => 'نرم‌افزار',
            'degree_level' => 'bachelor',
            'education_system' => 'day',
            'admission_year' => 1403,
            'completed_credits' => 64,
            'postal_address' => 'نشانی پستی آزمون',
            'landline' => '02112345678',
            'mobile' => '09121234567',
        ]);
    }

    private function payload(User $supervisor, array $overrides = []): array
    {
        return array_merge([
            'supervisor_id' => $supervisor->id,
            'academic_semester' => 2,
            'academic_year' => 1405,
            'title' => 'عنوان پروژه آزمون',
            'short_description' => 'خلاصه عنوان و اهداف پروژه',
            'objectives' => 'هدف اصلی و اهداف فرعی پروژه',
            'project_description' => implode("\n", [
                str_repeat('شرح هدفمند پروژه رسمی و مسئله مورد بررسی. ', 3),
                str_repeat('توضیح دامنه و محدوده اجرای پروژه. ', 3),
                str_repeat('روش کلی و نتایج مورد انتظار از انجام پروژه. ', 3),
                str_repeat('گروه بهره‌مند و ارزش علمی و کاربردی پروژه. ', 3),
            ]),
            'methodology' => 'روش انجام کار شامل مراحل و منابع اطلاعات',
            'start_date' => '2027-01-10',
            'expected_end_date' => '2027-06-10',
            'beneficiary_community' => 'دانشجویان و گروه آموزشی',
            'required_facilities' => 'رایانه و دسترسی به منابع علمی',
            'additional_explanations' => 'توضیح تکمیلی برای فرم رسمی',
            'keywords' => ['سامانه', 'پروپوزال', 'دانشگاه'],
        ], $overrides);
    }

    private function proposal(User $student, User $supervisor, AcademicGroup $group): Proposal
    {
        return Proposal::create([
            'student_id' => $student->id,
            'supervisor_id' => $supervisor->id,
            'academic_group_id' => $group->id,
            'title' => 'پروپوزال آزمون',
            'project_description' => 'متن تاریخی برای آزمون پیگیری.',
            'methodology' => 'روش آزمون',
            'status' => 'supervisor_review',
            'submitted_at' => now(),
        ]);
    }
}

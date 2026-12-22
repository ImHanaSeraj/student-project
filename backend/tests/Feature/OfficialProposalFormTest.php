<?php

namespace Tests\Feature;

use App\Models\AcademicGroup;
use App\Models\Proposal;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class OfficialProposalFormTest extends TestCase
{
    use RefreshDatabase;

    public function test_submission_persists_official_fields_and_canonical_relationships_and_returns_tracking_code(): void
    {
        [$student, $supervisor, $group] = $this->participants('official-submit');
        Sanctum::actingAs($student);

        $response = $this->postJson('/api/proposals', $this->payload($supervisor))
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
            ->assertJsonPath('tracking.status', 'supervisor_review')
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

    public function test_submission_requires_four_to_thirty_two_estimated_description_lines_and_academic_term(): void
    {
        [$student, $supervisor] = $this->participants('official-validation');
        Sanctum::actingAs($student);

        $this->postJson('/api/proposals', $this->payload($supervisor, [
            'project_description' => str_repeat('شرح پروژه با جزئیات کافی. ', 5),
        ]))->assertUnprocessable()->assertJsonValidationErrors('project_description');

        $this->postJson('/api/proposals', $this->payload($supervisor, [
            'project_description' => str_repeat('شرح رسمی پروژه با جزئیات کافی برای بررسی دقیق. ', 90),
        ]))->assertUnprocessable()->assertJsonValidationErrors('project_description');

        $this->postJson('/api/proposals', $this->payload($supervisor, [
            'academic_semester' => 3,
            'academic_year' => null,
        ]))->assertUnprocessable()->assertJsonValidationErrors(['academic_semester', 'academic_year']);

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

        $this->postJson('/api/proposals', $this->payload($supervisor))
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

        $this->postJson('/api/proposals', $this->payload($wrongSupervisor))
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

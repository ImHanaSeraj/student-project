<?php

namespace Tests\Feature;

use App\Models\AcademicGroup;
use App\Models\ActivityLog;
use App\Models\Proposal;
use App\Models\ProposalApproval;
use App\Models\StudentProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StudentPortalDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_profile_get_put_persists_every_field_and_keeps_the_canonical_group(): void
    {
        $group = $this->group();
        $student = $this->user('portal.profile@example.test', ['student']);
        Sanctum::actingAs($student);

        $payload = [
            'student_id' => 'ST-2030',
            'academic_group' => $group->name,
            'semester_of_entry' => '1403-1',
            'field_of_study' => 'مهندسی نرم‌افزار',
            'specialization' => 'هوش مصنوعی',
            'degree_level' => 'bachelor',
            'education_system' => 'day',
            'admission_year' => 1403,
            'completed_credits' => 72,
            'postal_address' => 'تهران، خیابان نمونه',
            'landline' => '02112345678',
            'mobile' => '09121234567',
        ];

        $this->putJson('/api/student-profile', $payload)
            ->assertOk()
            ->assertJsonPath('profile.academic_group', 'مهندسی حرفه ای نرم افزار')
            ->assertJsonPath('profile.academic_group_id', $group->id)
            ->assertJsonPath('profile.student_id', 'ST-2030');

        $this->getJson('/api/student-profile')
            ->assertOk()
            ->assertJsonPath('profile.student_id', 'ST-2030')
            ->assertJsonPath('profile.semester_of_entry', '1403-1')
            ->assertJsonPath('profile.field_of_study', 'مهندسی نرم‌افزار')
            ->assertJsonPath('profile.specialization', 'هوش مصنوعی')
            ->assertJsonPath('profile.degree_level', 'bachelor')
            ->assertJsonPath('profile.education_system', 'day')
            ->assertJsonPath('profile.admission_year', 1403)
            ->assertJsonPath('profile.completed_credits', 72)
            ->assertJsonPath('profile.postal_address', 'تهران، خیابان نمونه')
            ->assertJsonPath('profile.landline', '02112345678')
            ->assertJsonPath('profile.mobile', '09121234567');

        $this->assertDatabaseHas('student_profiles', [
            'user_id' => $student->id,
            'student_id' => 'ST-2030',
            'academic_group' => 'مهندسی حرفه ای نرم افزار',
            'academic_group_id' => $group->id,
            'completed_credits' => 72,
        ]);
        $this->assertSame(['student'], $student->fresh()->roleNames());
    }

    public function test_profile_update_ignores_client_supplied_authenticated_name_and_email(): void
    {
        $student = $this->user('portal.profile-identity@example.test', ['student']);
        $originalName = $student->name;
        $originalEmail = $student->email;
        Sanctum::actingAs($student);

        $this->putJson('/api/student-profile', [
            'academic_group' => $this->group()->name,
            'student_id' => 'IDENTITY-GUARD-1',
            'name' => 'نام ارسالی غیرمعتبر',
            'email' => 'changed@example.test',
        ])->assertOk();

        $this->assertSame($originalName, $student->fresh()->name);
        $this->assertSame($originalEmail, $student->fresh()->email);
        $this->assertDatabaseHas('student_profiles', [
            'user_id' => $student->id,
            'student_id' => 'IDENTITY-GUARD-1',
        ]);
    }

    public function test_profile_updates_are_audited_without_copying_private_values_into_metadata(): void
    {
        $student = $this->user('portal.profile-audit@example.test', ['student']);
        Sanctum::actingAs($student);

        $this->putJson('/api/student-profile', [
            'academic_group' => $this->group()->name,
            'student_id' => 'AUDIT-PRIVATE-1',
            'mobile' => '09129998877',
            'postal_address' => 'Private profile audit address',
        ])->assertOk();

        $profile = StudentProfile::query()->where('user_id', $student->id)->firstOrFail();
        $audit = ActivityLog::query()->where('action', 'student.profile.updated')->firstOrFail();

        $this->assertSame($student->id, $audit->actor_id);
        $this->assertSame('student_profile', $audit->target_type);
        $this->assertSame($profile->id, $audit->target_id);
        $this->assertContains('student_id', $audit->metadata['fields']);
        $this->assertContains('mobile', $audit->metadata['fields']);
        $this->assertContains('postal_address', $audit->metadata['fields']);
        $this->assertStringNotContainsString('09129998877', $audit->toJson());
        $this->assertStringNotContainsString('Private profile audit address', $audit->toJson());

        $this->putJson('/api/student-profile', [
            'academic_group' => $this->group()->name,
            'student_id' => 'AUDIT-PRIVATE-2',
            'mobile' => '09128887766',
            'postal_address' => 'Updated private profile audit address',
        ])->assertOk();

        $updatedAudit = ActivityLog::query()
            ->where('action', 'student.profile.updated')
            ->latest('id')
            ->firstOrFail();
        $this->assertContains('student_id', $updatedAudit->metadata['fields']);
        $this->assertContains('mobile', $updatedAudit->metadata['fields']);
        $this->assertContains('postal_address', $updatedAudit->metadata['fields']);
        $this->assertStringNotContainsString('09128887766', $updatedAudit->toJson());
        $this->assertStringNotContainsString('Updated private profile audit address', $updatedAudit->toJson());
    }

    public function test_profile_survives_logout_and_a_new_login_session(): void
    {
        $group = $this->group();
        $student = $this->user('portal.profile-session@example.test', ['student']);
        $password = 'Portal-Test-Password-91!';

        $login = $this->postJson('/api/login', ['email' => $student->email, 'password' => $password])
            ->assertOk();
        $firstToken = $login->json('token');
        $this->withToken($firstToken)->putJson('/api/student-profile', [
            'academic_group' => $group->name,
            'student_id' => 'SESSION-1',
            'mobile' => '09120000000',
        ])->assertOk();
        $this->withToken($firstToken)->postJson('/api/logout')->assertOk();

        $secondToken = $this->postJson('/api/login', ['email' => $student->email, 'password' => $password])
            ->assertOk()
            ->json('token');
        $this->withToken($secondToken)->getJson('/api/student-profile')
            ->assertOk()
            ->assertJsonPath('profile.student_id', 'SESSION-1')
            ->assertJsonPath('profile.mobile', '09120000000');
    }

    public function test_profile_rejects_phone_lengths_that_cannot_fit_the_existing_sqlite_columns(): void
    {
        $student = $this->user('portal.profile-validation@example.test', ['student']);
        Sanctum::actingAs($student);

        $this->putJson('/api/student-profile', [
            'academic_group' => $this->group()->name,
            'mobile' => str_repeat('1', 21),
        ])->assertUnprocessable()->assertJsonValidationErrors('mobile');
    }

    public function test_student_can_only_read_and_update_their_own_profile(): void
    {
        $group = $this->group();
        $owner = $this->user('portal.profile-owner@example.test', ['student']);
        $other = $this->user('portal.profile-other@example.test', ['student']);
        StudentProfile::create([
            'user_id' => $owner->id,
            'academic_group' => $group->name,
            'academic_group_id' => $group->id,
            'student_id' => 'OWNER-1',
        ]);
        Sanctum::actingAs($other);

        $this->getJson('/api/student-profile')->assertOk()->assertJsonPath('profile.student_id', null);
        $this->putJson('/api/student-profile', [
            'academic_group' => $group->name,
            'student_id' => 'OTHER-1',
        ])->assertOk();

        $this->assertDatabaseHas('student_profiles', ['user_id' => $owner->id, 'student_id' => 'OWNER-1']);
        $this->assertDatabaseHas('student_profiles', ['user_id' => $other->id, 'student_id' => 'OTHER-1']);
    }

    public function test_student_proposal_list_details_and_review_history_are_owner_scoped(): void
    {
        $student = $this->user('portal.proposal-owner@example.test', ['student']);
        $other = $this->user('portal.proposal-other@example.test', ['student']);
        $reviewer = $this->user('portal.proposal-reviewer@example.test', ['supervisor']);
        $proposal = $this->proposal($student, 'revision_requested');
        ProposalApproval::create([
            'proposal_id' => $proposal->id,
            'reviewer_id' => $reviewer->id,
            'stage' => 'supervisor',
            'decision' => 'revision_requested',
            'comments' => 'شرح روش اجرا را دقیق‌تر کنید.',
            'reviewed_at' => now()->subDay(),
        ]);
        // A second review at the same stage must remain in the audit history.
        ProposalApproval::create([
            'proposal_id' => $proposal->id,
            'reviewer_id' => $reviewer->id,
            'stage' => 'supervisor',
            'decision' => 'approved',
            'comments' => 'اصلاح انجام شد و پذیرفته شد.',
            'reviewed_at' => now(),
        ]);

        Sanctum::actingAs($student);
        $this->getJson('/api/proposals')
            ->assertOk()
            ->assertJsonFragment(['id' => $proposal->id, 'status' => 'revision_requested']);
        $this->getJson('/api/proposals/'.$proposal->id)
            ->assertOk()
            ->assertJsonPath('proposal.approvals.0.comments', 'شرح روش اجرا را دقیق‌تر کنید.')
            ->assertJsonFragment(['decision' => 'revision_requested'])
            ->assertJsonFragment(['decision' => 'approved']);

        Sanctum::actingAs($other);
        $this->getJson('/api/proposals')->assertOk()->assertJsonPath('proposals', []);
        $this->getJson('/api/proposals/'.$proposal->id)->assertNotFound();
    }

    public function test_student_uploads_and_downloads_only_files_attached_to_their_proposals(): void
    {
        Storage::fake('local');
        $owner = $this->user('portal.file-owner@example.test', ['student']);
        $other = $this->user('portal.file-other@example.test', ['student']);
        $proposal = $this->proposal($owner, 'supervisor_review');
        $otherProposal = $this->proposal($other, 'supervisor_review');

        Sanctum::actingAs($owner);
        $response = $this->post('/api/proposals/'.$proposal->id.'/files', [
            'file' => $this->validPdfUpload('proposal.pdf'),
            'file_type' => 'attachment',
        ], ['Accept' => 'application/json'])->assertCreated();
        $fileId = $response->json('file.id');
        $this->assertDatabaseHas('proposal_files', [
            'id' => $fileId,
            'proposal_id' => $proposal->id,
            'uploaded_by' => $owner->id,
            'original_name' => 'proposal.pdf',
        ]);
        $this->getJson('/api/proposals/'.$proposal->id.'/files')
            ->assertOk()
            ->assertJsonFragment(['id' => $fileId, 'original_name' => 'proposal.pdf'])
            ->assertJsonMissingPath('files.0.file_path');
        $this->get('/api/proposals/'.$proposal->id.'/files/'.$fileId.'/download')
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get('/api/proposals/'.$proposal->id.'/files/'.$fileId.'/view')
            ->assertOk()
            ->assertHeader('Content-Disposition', 'inline; filename="proposal.pdf"; filename*=UTF-8\'\'proposal.pdf');

        Sanctum::actingAs($other);
        $this->getJson('/api/proposals/'.$proposal->id.'/files')->assertNotFound();
        $this->get('/api/proposals/'.$proposal->id.'/files/'.$fileId.'/download')->assertNotFound();
        $this->post('/api/proposals/'.$proposal->id.'/files', [
            'file' => UploadedFile::fake()->create('intrusion.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertNotFound();
        $this->getJson('/api/proposals/'.$otherProposal->id.'/files')->assertOk()->assertJsonPath('files', []);
    }

    public function test_student_upload_accepts_real_supported_formats_and_rejects_extension_spoofing(): void
    {
        Storage::fake('local');
        $student = $this->user('portal.file-formats@example.test', ['student']);
        $proposal = $this->proposal($student, 'draft');
        Sanctum::actingAs($student);

        $validUploadResponses = [];
        foreach (['doc', 'docx', 'odt', 'rtf', 'jpg', 'png'] as $extension) {
            $upload = $this->fixtureUpload($extension);
            $validUploadResponses[$extension] = $this->postJson(
                '/api/proposals/'.$proposal->id.'/files',
                ['file' => $upload],
            );

            $spoofed = UploadedFile::fake()->createWithContent(
                'spoofed.'.$extension,
                'Plain text cannot be accepted as a '.$extension.' file.',
            );
            $this->postJson('/api/proposals/'.$proposal->id.'/files', ['file' => $spoofed])
                ->assertUnprocessable()
                ->assertJsonValidationErrors('file');

            if ($extension === 'doc') {
                $malformedCompoundFile = file_get_contents(base_path('tests/Fixtures/proposal-files/valid.doc'));
                $this->assertIsString($malformedCompoundFile);
                $malformedCompoundFile = substr_replace($malformedCompoundFile, str_repeat("X\0", 12), 1024 + 128, 24);
                $forgedDoc = UploadedFile::fake()->createWithContent('forged.doc', $malformedCompoundFile);
                $this->postJson('/api/proposals/'.$proposal->id.'/files', ['file' => $forgedDoc])
                    ->assertUnprocessable()
                    ->assertJsonValidationErrors('file');
            }
        }

        $statusByFormat = [];
        $responseDetailsByFormat = [];
        foreach ($validUploadResponses as $extension => $response) {
            $statusByFormat[$extension] = $response->getStatusCode();
            $responseDetailsByFormat[$extension] = $response->getContent();
        }
        $this->assertSame(
            array_fill_keys(['doc', 'docx', 'odt', 'rtf', 'jpg', 'png'], 201),
            $statusByFormat,
            'Each valid upload must return 201. Per-format response bodies: '.json_encode($responseDetailsByFormat, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        );
        $this->assertDatabaseCount('proposal_files', 6);
    }

    public function test_student_upload_rejects_unsupported_extensions_and_oversized_files(): void
    {
        Storage::fake('local');
        $student = $this->user('portal.file-validation@example.test', ['student']);
        $proposal = $this->proposal($student, 'draft');
        Sanctum::actingAs($student);

        $this->postJson('/api/proposals/'.$proposal->id.'/files', [
            'file' => UploadedFile::fake()->create('malware.exe', 10, 'application/octet-stream'),
        ])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson('/api/proposals/'.$proposal->id.'/files', [
            'file' => UploadedFile::fake()->createWithContent('forged.exe', "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n%%EOF\n"),
        ])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson('/api/proposals/'.$proposal->id.'/files', [
            'file' => UploadedFile::fake()->createWithContent('text-as-pdf.pdf', 'plain text, not a PDF document'),
        ])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->postJson('/api/proposals/'.$proposal->id.'/files', [
            'file' => UploadedFile::fake()->create('too-large.pdf', 20481, 'application/pdf'),
        ])->assertUnprocessable()->assertJsonValidationErrors('file');
        $this->assertDatabaseCount('proposal_files', 0);
    }

    private function fixtureUpload(string $extension): UploadedFile
    {
        $path = base_path('tests/Fixtures/proposal-files/valid.'.$extension);
        $this->assertFileExists($path);
        $contents = file_get_contents($path);
        $this->assertIsString($contents);

        return UploadedFile::fake()->createWithContent('valid.'.$extension, $contents);
    }

    private function validPdfUpload(string $name): UploadedFile
    {
        $content = "%PDF-1.4\n";
        $objects = [
            "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            "2 0 obj\n<< /Type /Pages /Kids [] /Count 0 >>\nendobj\n",
        ];
        $offsets = [0];

        foreach ($objects as $object) {
            $offsets[] = strlen($content);
            $content .= $object;
        }

        $crossReferenceOffset = strlen($content);
        $content .= "xref\n0 ".count($offsets)."\n0000000000 65535 f \n";
        foreach (array_slice($offsets, 1) as $offset) {
            $content .= str_pad((string) $offset, 10, '0', STR_PAD_LEFT)." 00000 n \n";
        }
        $content .= "trailer\n<< /Size ".count($offsets)." /Root 1 0 R >>\n"
            ."startxref\n{$crossReferenceOffset}\n%%EOF\n";

        return UploadedFile::fake()->createWithContent($name, $content);
    }

    private function group(): AcademicGroup
    {
        return AcademicGroup::query()->firstOrCreate(
            ['name' => 'مهندسی حرفه ای نرم افزار'],
            ['is_active' => true],
        );
    }

    private function user(string $email, array $roles): User
    {
        return User::create([
            'name' => 'Portal Test Account',
            'email' => $email,
            'password' => Hash::make('Portal-Test-Password-91!'),
            'role' => $roles[0],
            'roles' => $roles,
            'is_active' => true,
        ]);
    }

    private function proposal(User $student, string $status): Proposal
    {
        return Proposal::create([
            'student_id' => $student->id,
            'title' => 'Student portal test proposal',
            'project_description' => 'A proposal created for feature testing.',
            'methodology' => 'Feature test methodology',
            'status' => $status,
            'revision_stage' => $status === 'revision_requested' ? 'supervisor' : null,
            'submitted_at' => now(),
        ]);
    }
}

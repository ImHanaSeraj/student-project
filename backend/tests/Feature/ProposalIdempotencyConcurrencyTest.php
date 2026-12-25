<?php

namespace Tests\Feature;

use App\Http\Controllers\Api\ProposalController;
use App\Models\AcademicGroup;
use App\Models\Conversation;
use App\Models\Proposal;
use App\Models\RelationshipInstance;
use App\Models\StudentProfile;
use App\Models\User;
use App\Services\Messaging\RelationshipResolver;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class ProposalIdempotencyConcurrencyTest extends TestCase
{
    private string $databasePath;
    private string $temporaryDirectory;
    private array $originalDatabaseConfig;
    private string $studentId;
    private User $supervisor;
    private AcademicGroup $group;

    protected function setUp(): void
    {
        parent::setUp();
        if (!extension_loaded('pdo_sqlite') || !function_exists('pcntl_fork')) {
            $this->markTestSkipped('Concurrent SQLite feature test requires pdo_sqlite and pcntl.');
        }

        $this->temporaryDirectory = sys_get_temp_dir().'/proposal-idempotency-'.bin2hex(random_bytes(8));
        mkdir($this->temporaryDirectory, 0700, true);
        $this->databasePath = $this->temporaryDirectory.'/race-test.sqlite';
        $this->originalDatabaseConfig = [
            'database.default' => config('database.default'),
            'database.connections.sqlite.database' => config('database.connections.sqlite.database'),
            'database.connections.sqlite.url' => config('database.connections.sqlite.url'),
            'database.connections.sqlite.busy_timeout' => config('database.connections.sqlite.busy_timeout'),
        ];

        // Use an isolated, newly-created test database. This applies pending
        // migrations only; it never touches the configured application database.
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $this->databasePath,
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.busy_timeout' => 2000,
        ]);
        DB::purge('sqlite');
        Artisan::call('migrate', ['--force' => true]);

        $this->group = AcademicGroup::create([
            'name' => 'گروه آزمون هم‌زمانی',
            'is_active' => true,
        ]);
        $student = $this->user('idempotency-race-student@example.test', ['student']);
        $this->studentId = (string) $student->id;
        $student->academic_group_id = $this->group->id;
        $student->academic_group = $this->group->name;
        $student->save();
        $this->fillProfile($student);
        $this->supervisor = $this->user('idempotency-race-supervisor@example.test', ['supervisor']);
        $this->supervisor->academic_group_id = $this->group->id;
        $this->supervisor->academic_group = $this->group->name;
        $this->supervisor->save();
    }

    protected function tearDown(): void
    {
        if (isset($this->databasePath)) {
            DB::purge('sqlite');
            if (isset($this->temporaryDirectory)) {
                foreach (glob($this->temporaryDirectory.'/*') ?: [] as $path) {
                    if (is_dir($path)) {
                        foreach (glob($path.'/*') ?: [] as $child) {
                            @unlink($child);
                        }
                        @rmdir($path);
                    } else {
                        @unlink($path);
                    }
                }
                @rmdir($this->temporaryDirectory);
            }
            if (isset($this->originalDatabaseConfig)) {
                config($this->originalDatabaseConfig);
                DB::purge('sqlite');
            }
        }
        parent::tearDown();
    }

    public function test_two_concurrent_identical_requests_replay_once_without_repeating_side_effects(): void
    {
        $key = '8ee075c2-dcc5-43ec-b176-0c02b0d2c7b9';
        $payload = $this->payload();
        $statuses = $this->raceTwoRequests($key, $payload, $payload);

        sort($statuses);
        $this->assertSame([200, 201], $statuses);
        $this->assertDatabaseCount('proposals', 1);
        $this->assertDatabaseCount('proposal_keywords', 3);
        $this->assertDatabaseCount('internal_notifications', 2);
        $this->assertDatabaseCount('activity_logs', 1);
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('conversation_members', 2);
    }

    public function test_two_concurrent_requests_with_same_key_and_different_payload_return_one_conflict(): void
    {
        $key = 'c4d393b3-bcc6-4f62-83bb-c6e759df1c3c';
        $firstPayload = $this->payload();
        $secondPayload = array_merge($firstPayload, ['title' => 'عنوان متفاوت در درخواست هم‌زمان']);
        $statuses = $this->raceTwoRequests($key, $firstPayload, $secondPayload);

        sort($statuses);
        $this->assertSame([201, 409], $statuses);
        $this->assertDatabaseCount('proposals', 1);
        $this->assertDatabaseCount('proposal_keywords', 3);
        $this->assertDatabaseCount('internal_notifications', 2);
        $this->assertDatabaseCount('activity_logs', 1);
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('conversation_members', 2);
    }

    public function test_two_concurrent_provisioning_calls_for_one_episode_return_the_same_conversation(): void
    {
        $proposal = Proposal::query()->create([
            'student_id' => (int) $this->studentId,
            'supervisor_id' => $this->supervisor->id,
            'academic_group_id' => $this->group->id,
            'title' => 'Conversation provisioning race',
            'academic_semester' => 1,
            'academic_year' => 1405,
            'short_description' => 'Race fixture',
            'objectives' => 'Test idempotent conversation provisioning.',
            'project_description' => str_repeat('Concurrency fixture. ', 15),
            'methodology' => 'Parallel service calls',
            'start_date' => '2027-01-10',
            'expected_end_date' => '2027-06-10',
            'status' => 'draft',
        ]);
        $resolved = app(RelationshipResolver::class)->resolveForProposal($proposal);
        $attributes = $resolved[array_key_first($resolved)];
        $attributes['episode_number'] = 1;
        $attributes['started_at'] = now();
        $attributes['ended_at'] = null;
        $attributes['end_reason'] = null;
        $relationship = RelationshipInstance::query()->create($attributes);

        $barrier = $this->temporaryDirectory.'/conversation-create-race';
        mkdir($barrier, 0700, true);
        $resultPaths = [$barrier.'/result-0.json', $barrier.'/result-1.json'];
        $children = [];

        foreach ($resultPaths as $index => $resultPath) {
            $pid = pcntl_fork();
            if ($pid === -1) {
                $this->fail('Could not fork a concurrent conversation worker.');
            }
            if ($pid === 0) {
                try {
                    DB::purge('sqlite');
                    file_put_contents($barrier.'/ready-'.$index, 'ready', LOCK_EX);
                    $deadline = microtime(true) + 10;
                    do {
                        if (count(glob($barrier.'/ready-*') ?: []) >= 2) break;
                        usleep(1000);
                    } while (microtime(true) < $deadline);
                    $conversation = Conversation::createForRelationship((int) $relationship->id);
                    $result = ['public_id' => $conversation->public_id, 'status' => $conversation->status];
                } catch (\Throwable $exception) {
                    $result = ['error' => $exception::class, 'message' => $exception->getMessage()];
                }
                file_put_contents($resultPath, json_encode($result, JSON_THROW_ON_ERROR), LOCK_EX);
                exit(0);
            }
            $children[] = $pid;
        }

        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
            $this->assertTrue(pcntl_wifexited($status), 'Concurrent conversation worker did not exit normally.');
        }

        DB::purge('sqlite');
        $results = array_map(
            fn (string $path): array => json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR),
            $resultPaths,
        );
        $this->assertArrayNotHasKey('error', $results[0], json_encode($results[0]));
        $this->assertArrayNotHasKey('error', $results[1], json_encode($results[1]));
        $this->assertSame($results[0]['public_id'], $results[1]['public_id']);
        $this->assertSame(Conversation::STATUS_OPEN, $results[0]['status']);
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('conversation_members', 2);
    }

    /** Start two independent PHP processes and hold both at model creation until both have entered the race. */
    private function raceTwoRequests(string $key, array $firstPayload, array $secondPayload): array
    {
        $barrier = $this->temporaryDirectory.'/barrier-'.str_replace('-', '', $key);
        mkdir($barrier, 0700, true);
        $payloads = [$firstPayload, $secondPayload];
        $resultPaths = [];
        $children = [];

        Proposal::creating(function (Proposal $proposal) use ($key, $barrier): void {
            if ($proposal->submission_idempotency_key !== $key) return;

            file_put_contents($barrier.'/ready-'.getmypid(), 'ready', LOCK_EX);
            $deadline = microtime(true) + 10;
            do {
                $ready = glob($barrier.'/ready-*') ?: [];
                if (count($ready) >= 2) return;
                usleep(1000);
            } while (microtime(true) < $deadline);

            throw new \RuntimeException('Concurrent request barrier timed out.');
        });

        foreach ($payloads as $index => $payload) {
            $resultPath = $barrier.'/result-'.$index.'.json';
            $resultPaths[] = $resultPath;
            $pid = pcntl_fork();
            if ($pid === -1) {
                $this->fail('Could not fork a concurrent request worker.');
            }
            if ($pid === 0) {
                try {
                    DB::purge('sqlite');
                    $student = User::query()->findOrFail((int) $this->studentId);
                    $request = Request::create('/api/proposals', 'POST', $payload, [], [], [
                        'HTTP_ACCEPT' => 'application/json',
                        'HTTP_IDEMPOTENCY_KEY' => $key,
                    ]);
                    $request->setUserResolver(static fn () => $student);
                    $response = app(ProposalController::class)->store($request);
                    $result = ['status' => $response->getStatusCode()];
                } catch (HttpExceptionInterface $exception) {
                    $result = ['status' => $exception->getStatusCode()];
                } catch (QueryException $exception) {
                    $result = ['status' => 599, 'error' => $exception::class];
                } catch (\Throwable $exception) {
                    $result = ['status' => 598, 'error' => $exception::class];
                }
                file_put_contents($resultPath, json_encode($result, JSON_THROW_ON_ERROR), LOCK_EX);
                exit(0);
            }
            $children[] = $pid;
        }

        foreach ($children as $pid) {
            pcntl_waitpid($pid, $status);
            $this->assertTrue(pcntl_wifexited($status), 'Concurrent worker did not exit normally.');
        }

        $results = [];
        DB::purge('sqlite');
        foreach ($resultPaths as $resultPath) {
            $this->assertFileExists($resultPath);
            $results[] = json_decode(file_get_contents($resultPath), true, flags: JSON_THROW_ON_ERROR);
        }

        return array_column($results, 'status');
    }

    private function payload(): array
    {
        return [
            'supervisor_id' => $this->supervisor->id,
            'academic_semester' => 1,
            'academic_year' => 1405,
            'title' => 'عنوان پروپوزال هم‌زمان',
            'short_description' => 'خلاصه هدف پژوهش',
            'objectives' => 'هدف‌های پژوهش هم‌زمان',
            'project_description' => implode("\n", [
                str_repeat('شرح مسئله و محدوده پژوهش برای آزمون هم‌زمانی. ', 3),
                str_repeat('جزئیات روش و دامنه اجرای پروژه به‌صورت کامل. ', 3),
                str_repeat('نتایج مورد انتظار و گروه بهره‌مند از پژوهش. ', 3),
                str_repeat('ارزش کاربردی و علمی این طرح پژوهشی. ', 3),
            ]),
            'methodology' => 'روش اجرای پژوهش و مراحل پیشنهادی',
            'start_date' => '2027-01-10',
            'expected_end_date' => '2027-06-10',
            'beneficiary_community' => 'گروه آموزشی',
            'required_facilities' => 'رایانه و منابع علمی',
            'additional_explanations' => 'توضیح تکمیلی',
            'keywords' => ['هم‌زمانی', 'سامانه', 'پژوهش'],
        ];
    }

    private function user(string $email, array $roles): User
    {
        return User::create([
            'name' => 'کاربر آزمون هم‌زمانی',
            'email' => $email,
            'password' => Hash::make('Concurrency-Test-Password-83!'),
            'role' => $roles[0],
            'roles' => $roles,
            'is_active' => true,
        ]);
    }

    private function fillProfile(User $student): void
    {
        StudentProfile::create([
            'user_id' => $student->id,
            'student_id' => 'RACE-'.substr(md5($student->email), 0, 8),
            'academic_group' => $this->group->name,
            'academic_group_id' => $this->group->id,
            'semester_of_entry' => '1403-1',
            'field_of_study' => 'مهندسی نرم‌افزار',
            'specialization' => 'نرم‌افزار',
            'degree_level' => 'bachelor',
            'education_system' => 'day',
            'admission_year' => 1403,
            'completed_credits' => 64,
            'postal_address' => 'نشانی آزمون هم‌زمانی',
            'landline' => '02112345678',
            'mobile' => '09121234567',
        ]);
    }
}

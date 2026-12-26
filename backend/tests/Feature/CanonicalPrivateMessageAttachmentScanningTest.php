<?php

namespace Tests\Feature;

use App\Models\PrivateConversation;
use App\Models\PrivateMessage;
use App\Models\PrivateMessageAttachment;
use App\Models\PrivateMessageAttachmentScanAttempt;
use App\Models\User;
use App\Services\Messaging\AttachmentScanner;
use App\Services\Messaging\CanonicalAttachmentScanResult;
use App\Services\Messaging\CanonicalAttachmentScanStatus;
use App\Services\Messaging\CanonicalAttachmentScanningService;
use App\Services\Messaging\ClamAvAttachmentScanner;
use App\Services\Messaging\ClamdProtocol;
use App\Services\Messaging\ClamdProtocolException;
use App\Services\Messaging\ClamdScanResponse;
use App\Services\Messaging\TcpClamdProtocol;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class CanonicalPrivateMessageAttachmentScanningTest extends TestCase
{
    use RefreshDatabase;

    private array $originalDatabaseEnvironment = [];

    protected function setUp(): void
    {
        $this->forceIsolatedSqliteEnvironment();
        parent::setUp();

        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);

        config([
            'attachment_scanning.disk' => 'message-attachments-private',
            'attachment_scanning.storage_prefix' => 'canonical-message-attachments/',
        ]);
        Storage::fake('message-attachments-private');
    }

    protected function beforeRefreshingDatabase(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);
        DB::purge('sqlite');
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            $this->restoreDatabaseEnvironment();
        }
    }

    public function test_production_binding_uses_clamd_and_never_a_fallback_scanner(): void
    {
        $this->assertInstanceOf(ClamAvAttachmentScanner::class, app(AttachmentScanner::class));
        $this->assertInstanceOf(TcpClamdProtocol::class, app(ClamdProtocol::class));
        $this->assertSame('message-attachments-private', config('attachment_scanning.disk'));
        $this->assertGreaterThan(0, config('attachment_scanning.clamd.connect_timeout_seconds'));
        $this->assertGreaterThan(0, config('attachment_scanning.clamd.read_timeout_seconds'));
    }

    public function test_actual_tcp_transport_returns_failed_when_clamd_is_unavailable(): void
    {
        $server = stream_socket_server('tcp://127.0.0.1:0', $errorNumber, $errorMessage);
        $this->assertIsResource($server);
        $address = stream_socket_get_name($server, false);
        fclose($server);
        $this->assertIsString($address);
        $port = (int) substr($address, (int) strrpos($address, ':') + 1);

        $bytes = 'no daemon listens on this just-released local port';
        $stream = fopen('php://temp', 'w+b');
        fwrite($stream, $bytes);
        rewind($stream);
        try {
            $scanner = new ClamAvAttachmentScanner(new TcpClamdProtocol(
                '127.0.0.1',
                $port,
                0.2,
                0.2,
                20 * 1024 * 1024,
            ));
            $result = $scanner->scanStream(1, $stream, hash('sha256', $bytes));
        } finally {
            fclose($stream);
        }

        $this->assertSame(CanonicalAttachmentScanStatus::FAILED, $result->outcome);
        $this->assertSame('scanner_unavailable', $result->errorCode);
        $this->assertNull($result->scannerVersion);
        $this->assertNull($result->scannedSha256);
    }

    public function test_clean_verdict_is_persisted_with_attachment_bound_digest_version_and_time(): void
    {
        [$attachment, $bytes] = $this->createAttachment();
        $result = $this->scanWithProtocol($attachment, $bytes, 'clean');

        $this->assertSame(CanonicalAttachmentScanStatus::CLEAN, $result->outcome);
        $this->assertSame($attachment->id, $result->attachmentId);
        $this->assertSame(hash('sha256', $bytes), $result->attachmentSha256);
        $this->assertSame(hash('sha256', $bytes), $result->scannedSha256);
        $this->assertSame('clamd', $result->scannerId);
        $this->assertSame('ClamAV 1.4.2/27500/Fri Dec 11 09:00:00 2026', $result->scannerVersion);
        $this->assertInstanceOf(\DateTimeImmutable::class, $result->scannedAt);

        $this->assertDatabaseHas('private_message_attachment_scan_results', [
            'private_message_attachment_id' => $attachment->id,
            'attachment_sha256' => hash('sha256', $bytes),
            'scanned_sha256' => hash('sha256', $bytes),
            'outcome' => 'clean',
            'scanner_id' => 'clamd',
            'scanner_version' => 'ClamAV 1.4.2/27500/Fri Dec 11 09:00:00 2026',
            'error_code' => null,
        ]);
        $this->assertNotNull(DB::table('private_message_attachment_scan_results')
            ->where('private_message_attachment_id', $attachment->id)->value('scanned_at'));
        $this->assertSame('pending', $attachment->fresh()->scan_status);
    }

    public function test_rejected_verdict_is_rejected_and_clamd_errors_fail_closed(): void
    {
        [$infected, $infectedBytes] = $this->createAttachment('test bytes marked FOUND by the test protocol');
        $rejected = $this->scanWithProtocol($infected, $infectedBytes, 'rejected');
        $this->assertSame($infected->id, $rejected->attachmentId);
        $this->assertSame(CanonicalAttachmentScanStatus::REJECTED, $rejected->outcome);

        [$scannerError, $scannerErrorBytes] = $this->createAttachment('scanner returned an error');
        $failed = $this->scanWithProtocol($scannerError, $scannerErrorBytes, 'error');
        $this->assertSame($scannerError->id, $failed->attachmentId);
        $this->assertSame(CanonicalAttachmentScanStatus::FAILED, $failed->outcome);
        $this->assertSame('clamd_scan_error', $failed->errorCode);

        [$timeout, $timeoutBytes] = $this->createAttachment('scanner timeout');
        $timeoutResult = $this->scanWithProtocol($timeout, $timeoutBytes, 'error', 'scanner_timeout');
        $this->assertSame($timeout->id, $timeoutResult->attachmentId);
        $this->assertSame(CanonicalAttachmentScanStatus::FAILED, $timeoutResult->outcome);
        $this->assertSame('scanner_timeout', $timeoutResult->errorCode);

        [$unavailable, $unavailableBytes] = $this->createAttachment('scanner is unavailable');
        $unavailableResult = $this->scanWithProtocol($unavailable, $unavailableBytes, 'error', 'scanner_unavailable');
        $this->assertSame($unavailable->id, $unavailableResult->attachmentId);
        $this->assertSame(CanonicalAttachmentScanStatus::FAILED, $unavailableResult->outcome);
        $this->assertSame('scanner_unavailable', $unavailableResult->errorCode);

        $this->assertSame(4, DB::table('private_message_attachment_scan_results')->count());
        $this->assertSame(0, DB::table('private_message_attachment_scan_results')->where('outcome', 'clean')->count());
    }

    public function test_digest_mismatch_is_recorded_as_failed_and_never_clean(): void
    {
        [$attachment, $bytes] = $this->createAttachment('actual immutable object bytes');
        $wrongDigest = str_repeat('b', 64);
        $result = $this->scanWithProtocol($attachment, $bytes, 'clean', null, $wrongDigest);

        $this->assertSame(CanonicalAttachmentScanStatus::FAILED, $result->outcome);
        $this->assertSame('attachment_digest_mismatch', $result->errorCode);
        $this->assertSame(hash('sha256', $bytes), $result->attachmentSha256);
        $this->assertSame($wrongDigest, $result->scannedSha256);
        $this->assertDatabaseHas('private_message_attachment_scan_results', [
            'private_message_attachment_id' => $attachment->id,
            'outcome' => 'failed',
            'error_code' => 'attachment_digest_mismatch',
            'scanned_sha256' => $wrongDigest,
        ]);
        $this->assertDatabaseMissing('private_message_attachment_scan_results', [
            'private_message_attachment_id' => $attachment->id,
            'outcome' => 'clean',
        ]);
    }

    public function test_scan_attempt_is_attachment_bound_and_old_clean_result_is_not_latest(): void
    {
        [$firstAttachment, $bytes] = $this->createAttachment('identical content for two different attachment rows');
        [$secondAttachment] = $this->createAttachment($bytes);

        $clean = $this->scanWithProtocol($firstAttachment, $bytes, 'clean');
        $service = app(CanonicalAttachmentScanningService::class);
        $firstLatest = $service->latestAttempt($firstAttachment);
        $this->assertNotNull($firstLatest);
        $this->assertSame('clean', $firstLatest->outcome);
        $this->assertSame($firstAttachment->id, $firstLatest->private_message_attachment_id);
        $this->assertNull($service->latestAttempt($secondAttachment));

        $failed = $this->scanWithProtocol($firstAttachment, $bytes, 'error');
        $this->assertSame(CanonicalAttachmentScanStatus::FAILED, $failed->outcome);
        $latestAfterFailure = $service->latestAttempt($firstAttachment);
        $this->assertNotNull($latestAfterFailure);
        $this->assertSame('failed', $latestAfterFailure->outcome);
        $this->assertSame($firstAttachment->id, $latestAfterFailure->private_message_attachment_id);
        $this->assertSame($clean->attachmentSha256, $latestAfterFailure->attachment_sha256);
    }

    public function test_old_clean_result_is_not_current_after_stored_bytes_change(): void
    {
        [$attachment, $originalBytes] = $this->createAttachment('original private object bytes');
        $clean = $this->scanWithProtocol($attachment, $originalBytes, 'clean');
        $this->assertSame(CanonicalAttachmentScanStatus::CLEAN, $clean->outcome);
        $this->assertNotNull(app(CanonicalAttachmentScanningService::class)->latestAttempt($attachment));

        Storage::disk('message-attachments-private')->put($attachment->storage_key, 'tampered replacement bytes');

        $this->assertNull(app(CanonicalAttachmentScanningService::class)->latestAttempt($attachment));
    }

    public function test_result_from_another_attachment_cannot_be_bound_to_this_attachment(): void
    {
        [$attachment, $bytes] = $this->createAttachment('bound attachment bytes');
        $fakeScanner = new class implements AttachmentScanner {
            public function scanStream(int $attachmentId, $stream, string $expectedSha256): CanonicalAttachmentScanResult
            {
                return new CanonicalAttachmentScanResult(
                    $attachmentId + 1,
                    $expectedSha256,
                    hash('sha256', (string) stream_get_contents($stream)),
                    CanonicalAttachmentScanStatus::CLEAN,
                    'test-clamd',
                    'ClamAV test build',
                    null,
                    new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
                );
            }
        };

        $result = (new CanonicalAttachmentScanningService($fakeScanner))->scanAttachment($attachment);

        $this->assertSame(CanonicalAttachmentScanStatus::FAILED, $result->outcome);
        $this->assertSame('scan_result_binding_mismatch', $result->errorCode);
        $this->assertSame($attachment->id, $result->attachmentId);
        $this->assertSame(hash('sha256', $bytes), $result->attachmentSha256);
        $this->assertDatabaseHas('private_message_attachment_scan_results', [
            'private_message_attachment_id' => $attachment->id,
            'outcome' => 'failed',
            'error_code' => 'scan_result_binding_mismatch',
        ]);
    }

    public function test_clean_cannot_be_forged_by_raw_insert_or_http_request_and_attempts_are_append_only(): void
    {
        $foreignKeys = DB::select("PRAGMA foreign_key_list('private_message_attachment_scan_results')");
        $this->assertCount(1, $foreignKeys);
        $this->assertSame('private_message_attachments', $foreignKeys[0]->table);
        $this->assertSame('RESTRICT', strtoupper($foreignKeys[0]->on_delete));

        [$attachment, $bytes] = $this->createAttachment('append only scan proof');
        $result = $this->scanWithProtocol($attachment, $bytes, 'clean');
        $this->assertSame(CanonicalAttachmentScanStatus::CLEAN, $result->outcome);

        $this->assertQueryRejected(fn () => DB::table('private_message_attachment_scan_results')->insert([
            'private_message_attachment_id' => $attachment->id,
            'attachment_sha256' => hash('sha256', $bytes),
            'scanned_sha256' => hash('sha256', $bytes),
            'outcome' => 'clean',
            'scanner_id' => 'caller',
            'scanner_version' => 'caller-supplied',
            'error_code' => null,
            'scanned_at' => now(),
        ]));

        $attempt = PrivateMessageAttachmentScanAttempt::query()
            ->where('private_message_attachment_id', $attachment->id)->firstOrFail();
        $this->assertQueryRejected(fn () => DB::table('private_message_attachment_scan_results')
            ->where('id', $attempt->id)->update(['outcome' => 'rejected']));
        $this->assertQueryRejected(fn () => DB::table('private_message_attachment_scan_results')
            ->where('id', $attempt->id)->delete());
        $this->assertDatabaseHas('private_message_attachment_scan_results', [
            'id' => $attempt->id,
            'outcome' => 'clean',
            'scanner_id' => 'clamd',
        ]);

        $actions = collect(Route::getRoutes())->map(fn ($route) => $route->getActionName());
        $this->assertFalse($actions->contains(fn (string $action): bool => str_contains($action, 'AttachmentScan')));
        $this->assertFalse($actions->contains(fn (string $action): bool => str_contains($action, 'PrivateMessageAttachmentController')));
    }

    public function test_path_traversal_storage_key_is_rejected_before_opening_or_scanning(): void
    {
        [$attachment] = $this->createAttachment(
            'path traversal should never reach the filesystem',
            'canonical-message-attachments/../outside.bin',
        );

        $result = app(CanonicalAttachmentScanningService::class)->scanAttachment($attachment);

        $this->assertSame(CanonicalAttachmentScanStatus::FAILED, $result->outcome);
        $this->assertSame('invalid_storage_reference', $result->errorCode);
        $this->assertNull($result->scannedSha256);
        $this->assertDatabaseHas('private_message_attachment_scan_results', [
            'private_message_attachment_id' => $attachment->id,
            'outcome' => 'failed',
            'error_code' => 'invalid_storage_reference',
        ]);
    }

    public function test_missing_private_object_is_recorded_failed_without_a_clean_fallback(): void
    {
        [$attachment] = $this->createAttachment('file that is removed before scanning');
        Storage::disk('message-attachments-private')->delete($attachment->storage_key);

        $result = app(CanonicalAttachmentScanningService::class)->scanAttachment($attachment);

        $this->assertSame(CanonicalAttachmentScanStatus::FAILED, $result->outcome);
        $this->assertSame('storage_read_failed', $result->errorCode);
        $this->assertSame(0, DB::table('private_message_attachment_scan_results')->where('outcome', 'clean')->count());
    }

    private function scanWithProtocol(
        PrivateMessageAttachment $attachment,
        string $bytes,
        string $verdict,
        ?string $errorCode = null,
        ?string $reportedDigest = null,
    ): CanonicalAttachmentScanResult {
        $protocol = new class($verdict, $errorCode, $reportedDigest) implements ClamdProtocol {
            public function __construct(
                private readonly string $verdict,
                private readonly ?string $errorCode,
                private readonly ?string $reportedDigest,
            ) {
            }

            public function scanStream($stream): ClamdScanResponse
            {
                if ($this->errorCode !== null) {
                    throw new ClamdProtocolException($this->errorCode);
                }

                $bytes = stream_get_contents($stream);
                if (! is_string($bytes)) {
                    throw new ClamdProtocolException('source_stream_read_failed');
                }

                return new ClamdScanResponse(
                    'ClamAV 1.4.2/27500/Fri Dec 11 09:00:00 2026',
                    $this->verdict,
                    $this->reportedDigest ?? hash('sha256', $bytes),
                );
            }
        };

        $this->assertSame(hash('sha256', $bytes), $attachment->sha256);

        return (new CanonicalAttachmentScanningService(new ClamAvAttachmentScanner($protocol)))
            ->scanAttachment($attachment);
    }

    /** @return array{PrivateMessageAttachment, string} */
    private function createAttachment(?string $contents = null, ?string $storageKey = null): array
    {
        $contents ??= 'canonical attachment test '.Str::uuid();
        $users = User::factory()->count(2)->create();
        $participantIds = [(int) $users[0]->id, (int) $users[1]->id];
        sort($participantIds);
        $conversation = PrivateConversation::query()->create([
            'participant_low_id' => $participantIds[0],
            'participant_high_id' => $participantIds[1],
        ]);
        $message = PrivateMessage::query()->create([
            'private_conversation_id' => $conversation->id,
            'sender_user_id' => $participantIds[0],
            'body' => 'Canonical scanner test message.',
            'idempotency_key' => (string) Str::uuid(),
        ]);

        $disk = (string) config('attachment_scanning.disk');
        $key = $storageKey ?? 'canonical-message-attachments/'.Str::uuid().'.bin';
        if (! str_contains($key, '..') && ! str_contains($key, "\\")) {
            Storage::disk($disk)->put($key, $contents);
        }
        $attachment = PrivateMessageAttachment::query()->create([
            'private_message_id' => $message->id,
            'storage_disk' => $disk,
            'storage_key' => $key,
            'original_name' => 'sample.bin',
            'detected_mime_type' => 'application/octet-stream',
            'extension' => 'bin',
            'byte_size' => strlen($contents),
            'sha256' => hash('sha256', $contents),
        ]);

        return [$attachment, $contents];
    }

    private function assertQueryRejected(callable $write): void
    {
        try {
            $write();
            $this->fail('The direct scan-result write should have been rejected.');
        } catch (QueryException) {
            // Database guards are the assertion target.
        }
    }

    private function forceIsolatedSqliteEnvironment(): void
    {
        foreach ([
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => ':memory:',
            'DB_URL' => '',
        ] as $key => $value) {
            $this->originalDatabaseEnvironment[$key] = [
                'process' => getenv($key),
                'env_exists' => array_key_exists($key, $_ENV),
                'env' => $_ENV[$key] ?? null,
                'server_exists' => array_key_exists($key, $_SERVER),
                'server' => $_SERVER[$key] ?? null,
            ];
            putenv($key.'='.$value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }

    private function restoreDatabaseEnvironment(): void
    {
        foreach ($this->originalDatabaseEnvironment as $key => $original) {
            if ($original['process'] === false) {
                putenv($key);
            } else {
                putenv($key.'='.$original['process']);
            }

            if ($original['env_exists']) {
                $_ENV[$key] = $original['env'];
            } else {
                unset($_ENV[$key]);
            }

            if ($original['server_exists']) {
                $_SERVER[$key] = $original['server'];
            } else {
                unset($_SERVER[$key]);
            }
        }
    }
}

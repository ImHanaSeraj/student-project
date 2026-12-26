<?php

namespace App\Services\Messaging;

use App\Models\PrivateMessageAttachment;
use App\Models\PrivateMessageAttachmentScanAttempt;
use Fiber;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PDO;
use RuntimeException;
use Throwable;
use WeakMap;

/**
 * Scans the bytes currently stored for one immutable Canonical attachment and
 * appends the scanner evidence. It accepts an attachment id, never a caller-
 * supplied verdict, so an HTTP payload cannot assert CLEAN.
 */
final class CanonicalAttachmentScanningService
{
    private const SQLITE_AUTH_FUNCTION = 'app_canonical_attachment_scan_authorized';

    private static ?WeakMap $sqliteScopes = null;

    public function __construct(private readonly AttachmentScanner $scanner)
    {
    }

    public function scanAttachment(PrivateMessageAttachment|int $attachment): CanonicalAttachmentScanResult
    {
        $attachmentId = $attachment instanceof PrivateMessageAttachment
            ? (int) $attachment->getKey()
            : $attachment;
        $row = DB::table('private_message_attachments')->where('id', $attachmentId)->first();
        if ($row === null) {
            throw (new ModelNotFoundException())->setModel(PrivateMessageAttachment::class, [$attachmentId]);
        }

        $expectedSha256 = strtolower((string) $row->sha256);
        if (! preg_match('/^[a-f0-9]{64}$/D', $expectedSha256)) {
            throw new RuntimeException('Canonical attachment metadata has no valid SHA-256 digest.');
        }

        $diskName = (string) config('attachment_scanning.disk');
        $storagePrefix = (string) config('attachment_scanning.storage_prefix');
        if (
            $diskName === ''
            || $row->storage_disk !== $diskName
            || ! $this->isAllowedStorageKey((string) $row->storage_key, $storagePrefix)
        ) {
            $result = $this->failed($attachmentId, $expectedSha256, 'invalid_storage_reference');
            $this->appendResult($result);

            return $result;
        }

        try {
            $stream = Storage::disk($diskName)->readStream((string) $row->storage_key);
            if (! is_resource($stream)) {
                throw new RuntimeException('Stored attachment stream is unavailable.');
            }
        } catch (Throwable) {
            $result = $this->failed($attachmentId, $expectedSha256, 'storage_read_failed');
            $this->appendResult($result);

            return $result;
        }

        try {
            $result = $this->scanner->scanStream($attachmentId, $stream, $expectedSha256);
        } catch (Throwable) {
            $result = $this->failed($attachmentId, $expectedSha256, 'scanner_internal_error');
        } finally {
            fclose($stream);
        }

        if (
            $result->attachmentId !== $attachmentId
            || ! hash_equals($expectedSha256, $result->attachmentSha256)
        ) {
            $result = new CanonicalAttachmentScanResult(
                $attachmentId,
                $expectedSha256,
                $result->scannedSha256,
                CanonicalAttachmentScanStatus::FAILED,
                'clamd',
                $result->scannerVersion,
                'scan_result_binding_mismatch',
                $result->scannedAt,
            );
        } elseif (
            $result->outcome !== CanonicalAttachmentScanStatus::FAILED
            && ! hash_equals($expectedSha256, (string) $result->scannedSha256)
        ) {
            $result = new CanonicalAttachmentScanResult(
                $attachmentId,
                $expectedSha256,
                $result->scannedSha256,
                CanonicalAttachmentScanStatus::FAILED,
                $result->scannerId,
                $result->scannerVersion,
                'attachment_digest_mismatch',
                $result->scannedAt,
            );
        }

        $this->appendResult($result);

        return $result;
    }

    /**
     * Return the newest evidence only when this attachment's currently stored bytes
     * still match its recorded digest. A delivery gate must verify the exact stream
     * it serves to avoid a time-of-check/time-of-use gap.
     */
    public function latestAttempt(PrivateMessageAttachment|int $attachment): ?PrivateMessageAttachmentScanAttempt
    {
        $attachmentId = $attachment instanceof PrivateMessageAttachment
            ? (int) $attachment->getKey()
            : $attachment;
        $row = DB::table('private_message_attachments')->where('id', $attachmentId)->first();
        if ($row === null) {
            throw (new ModelNotFoundException())->setModel(PrivateMessageAttachment::class, [$attachmentId]);
        }

        $diskName = (string) config('attachment_scanning.disk');
        $storagePrefix = (string) config('attachment_scanning.storage_prefix');
        if (
            $row->storage_disk !== $diskName
            || ! $this->isAllowedStorageKey((string) $row->storage_key, $storagePrefix)
            || ! $this->storedObjectMatchesDigest($diskName, (string) $row->storage_key, (string) $row->sha256)
        ) {
            return null;
        }

        $attemptId = DB::table('private_message_attachment_scan_results')
            ->where('private_message_attachment_id', $attachmentId)
            ->where('attachment_sha256', $row->sha256)
            ->orderByDesc('scanned_at')
            ->orderByDesc('id')
            ->value('id');

        return $attemptId === null
            ? null
            : PrivateMessageAttachmentScanAttempt::query()->findOrFail($attemptId);
    }

    private function storedObjectMatchesDigest(string $diskName, string $key, string $expectedSha256): bool
    {
        try {
            $stream = Storage::disk($diskName)->readStream($key);
            if (! is_resource($stream)) {
                return false;
            }

            try {
                $hash = hash_init('sha256');
                while (! feof($stream)) {
                    $chunk = fread($stream, 8192);
                    if (! is_string($chunk) || ($chunk === '' && ! feof($stream))) {
                        return false;
                    }
                    if ($chunk !== '') {
                        hash_update($hash, $chunk);
                    }
                }

                return hash_equals($expectedSha256, hash_final($hash));
            } finally {
                fclose($stream);
            }
        } catch (Throwable) {
            return false;
        }
    }

    private function isAllowedStorageKey(string $key, string $prefix): bool
    {
        if ($prefix === '' || ! str_ends_with($prefix, '/') || ! str_starts_with($key, $prefix)) {
            return false;
        }

        $filename = substr($key, strlen($prefix));
        if (str_contains($filename, '/') || str_contains($filename, '\\') || str_contains($filename, "\0")) {
            return false;
        }

        $parts = explode('.', $filename);
        if (count($parts) !== 2 || ! preg_match('/^[a-f0-9-]{36}$/D', $parts[0])) {
            return false;
        }

        return preg_match('/^[a-z0-9]{1,16}$/D', $parts[1]) === 1;
    }

    private function failed(int $attachmentId, string $expectedSha256, string $errorCode): CanonicalAttachmentScanResult
    {
        return new CanonicalAttachmentScanResult(
            $attachmentId,
            $expectedSha256,
            null,
            CanonicalAttachmentScanStatus::FAILED,
            'clamd',
            null,
            $errorCode,
            new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
        );
    }

    private function appendResult(CanonicalAttachmentScanResult $result): void
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Canonical scan-attempt persistence is supported only on SQLite.');
        }

        DB::transaction(function () use ($result, $connection): void {
            $this->withSqliteAuthorization($connection->getPdo(), function () use ($result): void {
                DB::table('private_message_attachment_scan_results')->insert([
                    'private_message_attachment_id' => $result->attachmentId,
                    'attachment_sha256' => $result->attachmentSha256,
                    'scanned_sha256' => $result->scannedSha256,
                    'outcome' => $result->outcome->value,
                    'scanner_id' => $result->scannerId,
                    'scanner_version' => $result->scannerVersion,
                    'error_code' => $result->errorCode,
                    'scanned_at' => $result->scannedAt->format('Y-m-d H:i:s.u'),
                ]);
            });
        }, 3);
    }

    private function withSqliteAuthorization(PDO $pdo, callable $operation): mixed
    {
        $scope = self::scopeFor($pdo);
        $key = self::executionKey();
        $scope->depths[$key] = ($scope->depths[$key] ?? 0) + 1;

        try {
            return $operation();
        } finally {
            $remaining = ($scope->depths[$key] ?? 1) - 1;
            if ($remaining > 0) {
                $scope->depths[$key] = $remaining;
            } else {
                unset($scope->depths[$key]);
            }
        }
    }

    private static function scopeFor(PDO $pdo): object
    {
        self::$sqliteScopes ??= new WeakMap();
        if (isset(self::$sqliteScopes[$pdo])) {
            return self::$sqliteScopes[$pdo];
        }

        $scope = (object) ['depths' => []];
        $registered = $pdo->sqliteCreateFunction(
            self::SQLITE_AUTH_FUNCTION,
            static fn (): int => isset($scope->depths[self::executionKey()]) ? 1 : 0,
            0,
        );
        if (! $registered) {
            throw new RuntimeException('Could not register the Canonical attachment scan authorization function.');
        }

        self::$sqliteScopes[$pdo] = $scope;

        return $scope;
    }

    private static function executionKey(): string
    {
        $fiber = Fiber::getCurrent();

        return $fiber === null ? 'main' : 'fiber:'.spl_object_id($fiber);
    }
}

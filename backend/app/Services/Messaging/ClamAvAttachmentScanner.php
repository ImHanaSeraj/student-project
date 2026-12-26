<?php

namespace App\Services\Messaging;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/** Production scanner adapter. Its only backend is a configured clamd protocol client. */
final class ClamAvAttachmentScanner implements AttachmentScanner
{
    public function __construct(private readonly ClamdProtocol $clamd)
    {
    }

    /** @param resource $stream */
    public function scanStream(int $attachmentId, $stream, string $expectedSha256): CanonicalAttachmentScanResult
    {
        $scannedAt = new DateTimeImmutable('now', new DateTimeZone('UTC'));

        try {
            $response = $this->clamd->scanStream($stream);
            $scannerVersion = $response->scannerVersion;
            $scannedSha256 = $response->scannedSha256;

            if (! preg_match('/^[a-f0-9]{64}$/D', $scannedSha256) || ! hash_equals($expectedSha256, $scannedSha256)) {
                return new CanonicalAttachmentScanResult(
                    $attachmentId,
                    $expectedSha256,
                    $scannedSha256,
                    CanonicalAttachmentScanStatus::FAILED,
                    'clamd',
                    $scannerVersion,
                    'attachment_digest_mismatch',
                    $scannedAt,
                );
            }

            $status = match ($response->verdict) {
                'clean' => CanonicalAttachmentScanStatus::CLEAN,
                'rejected' => CanonicalAttachmentScanStatus::REJECTED,
                default => CanonicalAttachmentScanStatus::FAILED,
            };

            return new CanonicalAttachmentScanResult(
                $attachmentId,
                $expectedSha256,
                $scannedSha256,
                $status,
                'clamd',
                $scannerVersion,
                $status === CanonicalAttachmentScanStatus::FAILED ? 'clamd_scan_error' : null,
                $scannedAt,
            );
        } catch (ClamdProtocolException $exception) {
            return $this->failedResult(
                $attachmentId,
                $expectedSha256,
                $exception->errorCode,
                $exception->scannerVersion,
                $exception->scannedSha256,
                $scannedAt,
            );
        } catch (Throwable) {
            return $this->failedResult(
                $attachmentId,
                $expectedSha256,
                'scanner_internal_error',
                null,
                null,
                $scannedAt,
            );
        }
    }

    private function failedResult(
        int $attachmentId,
        string $expectedSha256,
        string $errorCode,
        ?string $scannerVersion,
        ?string $scannedSha256,
        DateTimeImmutable $scannedAt,
    ): CanonicalAttachmentScanResult {
        if (! preg_match('/^[a-z0-9_-]{1,64}$/D', $errorCode)) {
            $errorCode = 'scanner_internal_error';
        }
        if ($scannerVersion !== null && ! preg_match('/^[A-Za-z0-9 .:\/_-]{1,128}$/D', $scannerVersion)) {
            $scannerVersion = null;
        }
        if ($scannedSha256 !== null && ! preg_match('/^[a-f0-9]{64}$/D', $scannedSha256)) {
            $scannedSha256 = null;
        }

        return new CanonicalAttachmentScanResult(
            $attachmentId,
            $expectedSha256,
            $scannedSha256,
            CanonicalAttachmentScanStatus::FAILED,
            'clamd',
            $scannerVersion,
            $errorCode,
            $scannedAt,
        );
    }
}

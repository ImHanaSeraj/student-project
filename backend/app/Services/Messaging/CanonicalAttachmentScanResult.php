<?php

namespace App\Services\Messaging;

use DateTimeImmutable;
use InvalidArgumentException;

/** Immutable, server-side evidence from one scanner attempt for one attachment. */
final readonly class CanonicalAttachmentScanResult
{
    public function __construct(
        public int $attachmentId,
        public string $attachmentSha256,
        public ?string $scannedSha256,
        public CanonicalAttachmentScanStatus $outcome,
        public string $scannerId,
        public ?string $scannerVersion,
        public ?string $errorCode,
        public DateTimeImmutable $scannedAt,
    ) {
        if ($attachmentId < 1 || ! self::isSha256($attachmentSha256)) {
            throw new InvalidArgumentException('A scan result requires a valid attachment id and expected SHA-256.');
        }

        if ($scannedSha256 !== null && ! self::isSha256($scannedSha256)) {
            throw new InvalidArgumentException('The observed scan digest must be a lowercase SHA-256 value.');
        }

        if (! preg_match('/^[a-z0-9._-]{1,64}$/D', $scannerId)) {
            throw new InvalidArgumentException('The scanner identifier has an invalid shape.');
        }

        if ($scannerVersion !== null && ! preg_match('/^[A-Za-z0-9 .:\/_-]{1,128}$/D', $scannerVersion)) {
            throw new InvalidArgumentException('The scanner version is invalid.');
        }

        if ($outcome === CanonicalAttachmentScanStatus::FAILED) {
            if ($errorCode === null || ! preg_match('/^[a-z0-9_-]{1,64}$/D', $errorCode)) {
                throw new InvalidArgumentException('Failed scan attempts require a safe error code.');
            }
        } elseif (
            $scannedSha256 !== $attachmentSha256
            || $scannerVersion === null
            || $errorCode !== null
        ) {
            throw new InvalidArgumentException('Clean and rejected results require matching bytes and scanner provenance.');
        }
    }

    private static function isSha256(string $digest): bool
    {
        return preg_match('/^[a-f0-9]{64}$/D', $digest) === 1;
    }
}

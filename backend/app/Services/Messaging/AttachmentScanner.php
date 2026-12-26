<?php

namespace App\Services\Messaging;

interface AttachmentScanner
{
    /** @param resource $stream */
    public function scanStream(int $attachmentId, $stream, string $expectedSha256): CanonicalAttachmentScanResult;
}

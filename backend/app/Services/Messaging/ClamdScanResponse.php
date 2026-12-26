<?php

namespace App\Services\Messaging;

final readonly class ClamdScanResponse
{
    public function __construct(
        public string $scannerVersion,
        public string $verdict,
        public string $scannedSha256,
    ) {
    }
}

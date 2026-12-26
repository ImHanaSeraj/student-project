<?php

namespace App\Services\Messaging;

use RuntimeException;

final class ClamdProtocolException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        public readonly ?string $scannerVersion = null,
        public readonly ?string $scannedSha256 = null,
    ) {
        parent::__construct($errorCode);
    }
}

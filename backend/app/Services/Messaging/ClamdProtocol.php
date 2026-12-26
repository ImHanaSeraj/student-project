<?php

namespace App\Services\Messaging;

interface ClamdProtocol
{
    /** @param resource $stream */
    public function scanStream($stream): ClamdScanResponse;
}

<?php

namespace App\Services\Messaging;

enum CanonicalAttachmentScanStatus: string
{
    case CLEAN = 'clean';
    case REJECTED = 'rejected';
    case FAILED = 'failed';
}

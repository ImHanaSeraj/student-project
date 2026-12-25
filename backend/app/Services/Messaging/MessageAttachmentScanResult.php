<?php

namespace App\Services\Messaging;

enum MessageAttachmentScanResult: string
{
    case CLEAN = 'clean';
    case REJECTED = 'rejected';
}

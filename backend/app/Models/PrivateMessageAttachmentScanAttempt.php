<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/** Read-only projection of append-only Canonical scanner evidence. */
class PrivateMessageAttachmentScanAttempt extends Model
{
    protected $table = 'private_message_attachment_scan_results';
    public $timestamps = false;

    protected $guarded = ['*'];

    protected function casts(): array
    {
        return [
            'scanned_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (): never {
            throw new LogicException('Scanner attempts may only be persisted by the internal scan service.');
        });

        static::updating(function (): never {
            throw new LogicException('Canonical scan attempts are append-only.');
        });

        static::deleting(function (): never {
            throw new LogicException('Canonical scan attempts are permanent.');
        });
    }

    public function attachment(): BelongsTo
    {
        return $this->belongsTo(PrivateMessageAttachment::class, 'private_message_attachment_id');
    }
}

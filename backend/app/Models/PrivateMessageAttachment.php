<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use LogicException;

/**
 * Canonical attachment metadata. Attachments remain pending until a real scanner
 * is integrated; this model deliberately provides no download or scan-result flow.
 */
class PrivateMessageAttachment extends Model
{
    protected $fillable = [
        'private_message_id',
        'storage_disk',
        'storage_key',
        'original_name',
        'detected_mime_type',
        'extension',
        'byte_size',
        'sha256',
    ];

    protected function casts(): array
    {
        return [
            'byte_size' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (PrivateMessageAttachment $attachment): void {
            if ($attachment->scan_status !== null && $attachment->scan_status !== 'pending') {
                throw new LogicException('Canonical attachments must remain pending until a scanner is integrated.');
            }

            $attachment->public_id ??= (string) Str::uuid();
            $attachment->scan_status = 'pending';
        });

        static::updating(function (): never {
            throw new LogicException('Canonical attachment metadata is immutable.');
        });

        static::deleting(function (): never {
            throw new LogicException('Canonical attachment history is permanent.');
        });
    }

    public function privateMessage(): BelongsTo
    {
        return $this->belongsTo(PrivateMessage::class, 'private_message_id');
    }

    public function scanAttempts(): HasMany
    {
        return $this->hasMany(PrivateMessageAttachmentScanAttempt::class, 'private_message_attachment_id')
            ->orderBy('scanned_at')->orderBy('id');
    }
}

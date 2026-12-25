<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use LogicException;

class MessageAttachment extends Model
{
    protected $fillable = [
        'public_id',
        'message_id',
        'conversation_id',
        'owner_user_id',
        'storage_disk',
        'storage_key',
        'original_name',
        'detected_mime_type',
        'extension',
        'byte_size',
        'sha256',
        'scan_status',
    ];

    protected function casts(): array
    {
        return [
            'byte_size' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (MessageAttachment $attachment): void {
            $attachment->public_id ??= (string) Str::uuid();
            $attachment->scan_status ??= 'pending';
        });

        static::updating(function (MessageAttachment $attachment): void {
            $unexpectedChanges = array_diff(array_keys($attachment->getDirty()), ['scan_status', 'updated_at']);
            if ($unexpectedChanges !== []) {
                throw new LogicException('Attachment ownership and storage metadata are immutable.');
            }

            if (
                $attachment->isDirty('scan_status')
                && ($attachment->getOriginal('scan_status') !== 'pending'
                    || !in_array($attachment->scan_status, ['clean', 'rejected'], true))
            ) {
                throw new LogicException('An attachment scan result can only transition once from pending.');
            }
        });

        static::deleting(function (): never {
            throw new LogicException('Attachment history is permanent and cannot be deleted.');
        });
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }
}

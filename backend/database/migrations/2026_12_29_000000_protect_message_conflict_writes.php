<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException(
                'Internal messaging conflict-write guards are supported only on SQLite in this phase.',
            );
        }

        // These predicates mirror every UNIQUE/PRIMARY KEY declared for messages:
        // id (primary key), public_id, (conversation_id, sender_user_id, idempotency_key),
        // and (id, conversation_id, sender_user_id). The last key includes the primary id,
        // but is retained explicitly so the guard tracks the declared schema exactly.
        DB::unprepared('DROP TRIGGER IF EXISTS messages_conflict_insert_guard');
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER messages_conflict_insert_guard
            BEFORE INSERT ON messages
            FOR EACH ROW
            WHEN (NEW.id IS NOT NULL AND EXISTS (
                    SELECT 1 FROM messages existing WHERE existing.id = NEW.id
                ))
              OR EXISTS (
                    SELECT 1 FROM messages existing WHERE existing.public_id = NEW.public_id
                )
              OR (NEW.idempotency_key IS NOT NULL AND EXISTS (
                    SELECT 1 FROM messages existing
                    WHERE existing.conversation_id = NEW.conversation_id
                      AND existing.sender_user_id = NEW.sender_user_id
                      AND existing.idempotency_key = NEW.idempotency_key
                ))
              OR (NEW.id IS NOT NULL AND EXISTS (
                    SELECT 1 FROM messages existing
                    WHERE existing.id = NEW.id
                      AND existing.conversation_id = NEW.conversation_id
                      AND existing.sender_user_id = NEW.sender_user_id
                ))
            BEGIN
                SELECT RAISE(ABORT, 'messages conflict writes are forbidden');
            END
        SQL);

        // These predicates mirror every UNIQUE/PRIMARY KEY declared for
        // message_attachments: id (primary key), public_id, and (storage_disk, storage_key).
        DB::unprepared('DROP TRIGGER IF EXISTS message_attachments_conflict_insert_guard');
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER message_attachments_conflict_insert_guard
            BEFORE INSERT ON message_attachments
            FOR EACH ROW
            WHEN (NEW.id IS NOT NULL AND EXISTS (
                    SELECT 1 FROM message_attachments existing WHERE existing.id = NEW.id
                ))
              OR EXISTS (
                    SELECT 1 FROM message_attachments existing
                    WHERE existing.public_id = NEW.public_id
                )
              OR EXISTS (
                    SELECT 1 FROM message_attachments existing
                    WHERE existing.storage_disk = NEW.storage_disk
                      AND existing.storage_key = NEW.storage_key
                )
            BEGIN
                SELECT RAISE(ABORT, 'message attachments conflict writes are forbidden');
            END
        SQL);
    }

    /** These history guards are forward-only; removing them would reopen conflict-write paths. */
    public function down(): void
    {
        throw new LogicException('SQLite internal messaging conflict-write guards are permanent.');
    }
};

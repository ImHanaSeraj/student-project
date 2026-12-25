<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException(
                'Internal messaging hardening guards are supported only on SQLite in this phase.',
            );
        }

        DB::transaction(function (): void {
            foreach ([
                'conversations_lifecycle_insert_authorization',
                'conversation_members_lifecycle_insert_authorization',
                'message_attachments_pending_insert_guard',
                'message_attachments_scan_result_authorization',
                'message_attachments_metadata_insert_guard',
            ] as $trigger) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
            }

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER conversations_lifecycle_insert_authorization
                BEFORE INSERT ON conversations
                FOR EACH ROW
                WHEN app_conversation_lifecycle_authorized() <> 1
                BEGIN
                    SELECT RAISE(ABORT, 'conversation inserts require the authorized lifecycle service');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER conversation_members_lifecycle_insert_authorization
                BEFORE INSERT ON conversation_members
                FOR EACH ROW
                WHEN app_conversation_lifecycle_authorized() <> 1
                BEGIN
                    SELECT RAISE(ABORT, 'conversation member inserts require the authorized lifecycle service');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER message_attachments_pending_insert_guard
                BEFORE INSERT ON message_attachments
                FOR EACH ROW
                WHEN NEW.scan_status IS NOT 'pending'
                BEGIN
                    SELECT RAISE(ABORT, 'new message attachments must start pending');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER message_attachments_scan_result_authorization
                BEFORE UPDATE OF scan_status ON message_attachments
                FOR EACH ROW
                WHEN NEW.scan_status IS NOT OLD.scan_status
                BEGIN
                    SELECT CASE
                        WHEN OLD.scan_status IS NOT 'pending'
                          OR NEW.scan_status IS NOT 'clean'
                             AND NEW.scan_status IS NOT 'rejected'
                        THEN RAISE(ABORT, 'attachment scan status may transition only once from pending')
                    END;
                    SELECT CASE
                        WHEN app_message_attachment_scan_authorized() <> 1
                        THEN RAISE(ABORT, 'attachment scan result requires the trusted scanner service')
                    END;
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER message_attachments_metadata_insert_guard
                BEFORE INSERT ON message_attachments
                FOR EACH ROW
                WHEN instr(CAST(NEW.storage_disk AS BLOB), X'00') > 0
                  OR length(NEW.storage_disk) > 40
                  OR instr(CAST(NEW.storage_key AS BLOB), X'00') > 0
                  OR length(NEW.storage_key) > 512
                  OR instr(CAST(NEW.original_name AS BLOB), X'00') > 0
                  OR length(NEW.original_name) > 255
                  OR instr(CAST(NEW.detected_mime_type AS BLOB), X'00') > 0
                  OR length(NEW.detected_mime_type) > 127
                  OR instr(CAST(NEW.extension AS BLOB), X'00') > 0
                  OR length(NEW.extension) > 16
                BEGIN
                    SELECT RAISE(ABORT, 'message attachment metadata contains NUL or exceeds its codepoint limit');
                END
            SQL);
        });
    }

    /** These history protections are forward-only and never rewrite existing rows. */
    public function down(): void
    {
        throw new LogicException('SQLite internal messaging hardening guards are permanent.');
    }
};

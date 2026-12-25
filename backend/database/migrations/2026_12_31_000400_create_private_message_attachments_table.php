<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Canonical messaging schema is supported only on SQLite in this phase.');
        }

        // Laravel's SQLite schema grammar does not auto-wrap migrations in a transaction.
        // Keep all table, index, and trigger DDL atomic if a later statement fails.
        DB::transaction(function (): void {
            DB::unprepared(<<<'SQL'
                CREATE TABLE private_message_attachments (
                    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                    public_id CHAR(36) NOT NULL,
                    private_message_id INTEGER NOT NULL,
                    storage_disk VARCHAR(40) NOT NULL,
                    storage_key VARCHAR(512) NOT NULL,
                    original_name VARCHAR(255) NOT NULL,
                    detected_mime_type VARCHAR(127) NOT NULL,
                    extension VARCHAR(16) NOT NULL,
                    byte_size INTEGER NOT NULL,
                    sha256 CHAR(64) NOT NULL,
                    scan_status VARCHAR(20) NOT NULL DEFAULT 'pending',
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    CONSTRAINT private_message_attachments_public_id_unique UNIQUE (public_id),
                    CONSTRAINT private_message_attachments_storage_key_unique UNIQUE (storage_disk, storage_key),
                    CONSTRAINT private_message_attachments_public_id_check CHECK (
                        length(public_id) = 36
                        AND substr(public_id, 9, 1) = '-'
                        AND substr(public_id, 14, 1) = '-'
                        AND substr(public_id, 19, 1) = '-'
                        AND substr(public_id, 24, 1) = '-'
                        AND length(replace(public_id, '-', '')) = 32
                        AND replace(public_id, '-', '') NOT GLOB '*[^0-9a-fA-F]*'
                    ),
                    CONSTRAINT private_message_attachments_storage_disk_check CHECK (
                        length(storage_disk) BETWEEN 1 AND 40
                        AND instr(CAST(storage_disk AS BLOB), X'00') = 0
                    ),
                    CONSTRAINT private_message_attachments_storage_key_check CHECK (
                        length(storage_key) BETWEEN 1 AND 512
                        AND instr(CAST(storage_key AS BLOB), X'00') = 0
                    ),
                    CONSTRAINT private_message_attachments_original_name_check CHECK (
                        length(trim(original_name)) BETWEEN 1 AND 255
                        AND instr(CAST(original_name AS BLOB), X'00') = 0
                    ),
                    CONSTRAINT private_message_attachments_mime_type_check CHECK (
                        length(detected_mime_type) BETWEEN 1 AND 127
                        AND instr(CAST(detected_mime_type AS BLOB), X'00') = 0
                    ),
                    CONSTRAINT private_message_attachments_extension_check CHECK (
                        length(extension) BETWEEN 1 AND 16
                        AND instr(CAST(extension AS BLOB), X'00') = 0
                    ),
                    CONSTRAINT private_message_attachments_byte_size_check CHECK (
                        byte_size BETWEEN 1 AND 20971520
                    ),
                    CONSTRAINT private_message_attachments_sha256_check CHECK (
                        length(sha256) = 64
                        AND sha256 NOT GLOB '*[^0-9a-f]*'
                    ),
                    CONSTRAINT private_message_attachments_scan_status_check CHECK (
                        scan_status = 'pending'
                    ),
                    CONSTRAINT private_message_attachments_private_message_fk
                        FOREIGN KEY (private_message_id) REFERENCES private_messages(id) ON DELETE RESTRICT
                )
            SQL);

            DB::statement(
                'CREATE INDEX private_message_attachments_message_order_idx '
                .'ON private_message_attachments (private_message_id, id)',
            );

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER private_message_attachments_conflict_insert_guard
                BEFORE INSERT ON private_message_attachments
                FOR EACH ROW
                WHEN (NEW.id IS NOT NULL AND EXISTS (
                        SELECT 1 FROM private_message_attachments existing WHERE existing.id = NEW.id
                    ))
                  OR EXISTS (
                        SELECT 1 FROM private_message_attachments existing WHERE existing.public_id = NEW.public_id
                    )
                  OR EXISTS (
                        SELECT 1 FROM private_message_attachments existing
                        WHERE existing.storage_disk = NEW.storage_disk
                          AND existing.storage_key = NEW.storage_key
                    )
                BEGIN
                    SELECT RAISE(ABORT, 'private message attachment conflicts cannot replace history');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER private_message_attachments_no_update
                BEFORE UPDATE ON private_message_attachments
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'private message attachment metadata is immutable');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER private_message_attachments_no_delete
                BEFORE DELETE ON private_message_attachments
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'private message attachment history is permanent');
                END
            SQL);
        });
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Canonical messaging schema is supported only on SQLite in this phase.');
        }

        DB::transaction(function (): void {
            DB::unprepared('DROP TRIGGER IF EXISTS private_message_attachments_conflict_insert_guard');
            DB::unprepared('DROP TRIGGER IF EXISTS private_message_attachments_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS private_message_attachments_no_delete');
            DB::statement('DROP INDEX IF EXISTS private_message_attachments_message_order_idx');
            DB::statement('DROP TABLE IF EXISTS private_message_attachments');
        });
    }
};

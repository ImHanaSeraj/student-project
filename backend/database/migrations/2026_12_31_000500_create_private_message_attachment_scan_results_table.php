<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Canonical attachment scan results are supported only on SQLite in this phase.');
        }

        DB::transaction(function (): void {
            DB::unprepared(<<<'SQL'
                CREATE TABLE private_message_attachment_scan_results (
                    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                    private_message_attachment_id INTEGER NOT NULL,
                    attachment_sha256 CHAR(64) NOT NULL,
                    scanned_sha256 CHAR(64),
                    outcome VARCHAR(10) NOT NULL,
                    scanner_id VARCHAR(64) NOT NULL,
                    scanner_version VARCHAR(128),
                    error_code VARCHAR(64),
                    scanned_at DATETIME NOT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    CONSTRAINT private_message_attachment_scan_result_attachment_fk
                        FOREIGN KEY (private_message_attachment_id)
                        REFERENCES private_message_attachments(id) ON DELETE RESTRICT,
                    CONSTRAINT private_message_attachment_scan_result_attachment_hash_check CHECK (
                        length(attachment_sha256) = 64
                        AND attachment_sha256 NOT GLOB '*[^0-9a-f]*'
                    ),
                    CONSTRAINT private_message_attachment_scan_result_scanned_hash_check CHECK (
                        scanned_sha256 IS NULL OR (
                            length(scanned_sha256) = 64
                            AND scanned_sha256 NOT GLOB '*[^0-9a-f]*'
                        )
                    ),
                    CONSTRAINT private_message_attachment_scan_result_outcome_check CHECK (
                        outcome IN ('clean', 'rejected', 'failed')
                    ),
                    CONSTRAINT private_message_attachment_scan_result_scanner_id_check CHECK (
                        length(trim(scanner_id)) BETWEEN 1 AND 64
                        AND instr(CAST(scanner_id AS BLOB), X'00') = 0
                    ),
                    CONSTRAINT private_message_attachment_scan_result_scanner_version_check CHECK (
                        scanner_version IS NULL OR (
                            length(trim(scanner_version)) BETWEEN 1 AND 128
                            AND instr(CAST(scanner_version AS BLOB), X'00') = 0
                        )
                    ),
                    CONSTRAINT private_message_attachment_scan_result_error_code_check CHECK (
                        error_code IS NULL OR (
                            length(error_code) BETWEEN 1 AND 64
                            AND error_code NOT GLOB '*[^a-z0-9_-]*'
                        )
                    ),
                    CONSTRAINT private_message_attachment_scan_result_provenance_check CHECK (
                        (outcome IN ('clean', 'rejected')
                            AND scanned_sha256 = attachment_sha256
                            AND scanner_version IS NOT NULL
                            AND error_code IS NULL)
                        OR (outcome = 'failed' AND error_code IS NOT NULL)
                    )
                )
            SQL);

            DB::statement(
                'CREATE INDEX private_message_attachment_scan_results_latest_idx '
                .'ON private_message_attachment_scan_results '
                .'(private_message_attachment_id, scanned_at, id)',
            );

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER private_message_attachment_scan_results_authorized_insert
                BEFORE INSERT ON private_message_attachment_scan_results
                FOR EACH ROW
                WHEN app_canonical_attachment_scan_authorized() <> 1
                  OR NOT EXISTS (
                    SELECT 1 FROM private_message_attachments attachment
                    WHERE attachment.id = NEW.private_message_attachment_id
                      AND attachment.sha256 = NEW.attachment_sha256
                  )
                BEGIN
                    SELECT RAISE(ABORT, 'canonical scan results require the internal service and current attachment digest');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER private_message_attachment_scan_results_conflict_insert_guard
                BEFORE INSERT ON private_message_attachment_scan_results
                FOR EACH ROW
                WHEN NEW.id IS NOT NULL AND EXISTS (
                    SELECT 1 FROM private_message_attachment_scan_results existing WHERE existing.id = NEW.id
                )
                BEGIN
                    SELECT RAISE(ABORT, 'scan attempt conflicts cannot replace scan history');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER private_message_attachment_scan_results_no_update
                BEFORE UPDATE ON private_message_attachment_scan_results
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'canonical attachment scan results are append-only');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER private_message_attachment_scan_results_no_delete
                BEFORE DELETE ON private_message_attachment_scan_results
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'canonical attachment scan results are permanent');
                END
            SQL);
        });
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Canonical attachment scan results are supported only on SQLite in this phase.');
        }

        DB::transaction(function (): void {
            DB::unprepared('DROP TRIGGER IF EXISTS private_message_attachment_scan_results_authorized_insert');
            DB::unprepared('DROP TRIGGER IF EXISTS private_message_attachment_scan_results_conflict_insert_guard');
            DB::unprepared('DROP TRIGGER IF EXISTS private_message_attachment_scan_results_no_update');
            DB::unprepared('DROP TRIGGER IF EXISTS private_message_attachment_scan_results_no_delete');
            DB::statement('DROP INDEX IF EXISTS private_message_attachment_scan_results_latest_idx');
            DB::statement('DROP TABLE IF EXISTS private_message_attachment_scan_results');
        });
    }
};

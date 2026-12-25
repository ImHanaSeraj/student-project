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

        // Laravel's SQLite schema grammar does not wrap migrations in a transaction.
        DB::transaction(function (): void {
            DB::unprepared(<<<'SQL'
                CREATE TABLE private_conversation_legacy_sources (
                    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                    private_conversation_id INTEGER NOT NULL,
                    legacy_conversation_id INTEGER NOT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    CONSTRAINT private_conversation_legacy_source_unique UNIQUE (legacy_conversation_id),
                    CONSTRAINT private_conversation_legacy_source_private_fk
                        FOREIGN KEY (private_conversation_id) REFERENCES private_conversations(id) ON DELETE RESTRICT,
                    CONSTRAINT private_conversation_legacy_source_legacy_fk
                        FOREIGN KEY (legacy_conversation_id) REFERENCES conversations(id) ON DELETE RESTRICT
                )
            SQL);

            DB::statement('CREATE INDEX private_conversation_legacy_sources_private_idx ON private_conversation_legacy_sources (private_conversation_id)');

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER private_conversation_legacy_sources_match_insert
                BEFORE INSERT ON private_conversation_legacy_sources
                FOR EACH ROW
                WHEN EXISTS (
                    SELECT 1
                    FROM conversations legacy
                    JOIN relationship_instances relationship
                      ON relationship.id = legacy.relationship_instance_id
                    JOIN private_conversations canonical
                      ON canonical.id = NEW.private_conversation_id
                    WHERE legacy.id = NEW.legacy_conversation_id
                      AND (
                          relationship.participant_low_id <> canonical.participant_low_id
                          OR relationship.participant_high_id <> canonical.participant_high_id
                      )
                )
                BEGIN
                    SELECT RAISE(ABORT, 'legacy conversation participants do not match canonical thread');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER private_conversation_legacy_sources_conflict_insert_guard
                BEFORE INSERT ON private_conversation_legacy_sources
                FOR EACH ROW
                WHEN (NEW.id IS NOT NULL AND EXISTS (
                        SELECT 1 FROM private_conversation_legacy_sources existing WHERE existing.id = NEW.id
                    ))
                  OR EXISTS (
                        SELECT 1 FROM private_conversation_legacy_sources existing
                        WHERE existing.legacy_conversation_id = NEW.legacy_conversation_id
                    )
                BEGIN
                    SELECT RAISE(ABORT, 'legacy source conflicts cannot replace history');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER private_conversation_legacy_sources_no_update
                BEFORE UPDATE ON private_conversation_legacy_sources
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'legacy source mappings are immutable');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER private_conversation_legacy_sources_no_delete
                BEFORE DELETE ON private_conversation_legacy_sources
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'legacy source mappings are permanent');
                END
            SQL);
        });
    }

    public function down(): void
    {
        throw new LogicException('Legacy history mappings are forward-only and cannot be dropped.');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->assertSqlite();

        // Laravel's SQLite schema grammar does not wrap migrations in a transaction.
        DB::transaction(function (): void {
            // UUID shape is produced by the Canonical Eloquent model in this stage;
            // the schema enforces presence and uniqueness, not UUID syntax. There is
            // no raw-SQL application writer or public API requiring a format CHECK yet.
            DB::unprepared(<<<'SQL'
                CREATE TABLE private_conversations (
                    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                    public_id CHAR(36) NOT NULL,
                    participant_low_id INTEGER NOT NULL,
                    participant_high_id INTEGER NOT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    CONSTRAINT private_conversations_public_id_unique UNIQUE (public_id),
                    CONSTRAINT private_conversations_pair_unique UNIQUE (participant_low_id, participant_high_id),
                    CONSTRAINT private_conversations_canonical_pair_check CHECK (participant_low_id < participant_high_id),
                    CONSTRAINT private_conversations_low_user_fk
                        FOREIGN KEY (participant_low_id) REFERENCES users(id) ON DELETE RESTRICT,
                    CONSTRAINT private_conversations_high_user_fk
                        FOREIGN KEY (participant_high_id) REFERENCES users(id) ON DELETE RESTRICT
                )
            SQL);

            // A valid raw INSERT is not claimed to be a Service authorization bypass
            // barrier. These guards preserve immutable identity/history and prevent
            // conflict policies such as INSERT OR REPLACE from replacing a row.
            DB::unprepared(<<<'SQL'
                CREATE TRIGGER private_conversations_conflict_insert_guard
                BEFORE INSERT ON private_conversations
                FOR EACH ROW
                WHEN (NEW.id IS NOT NULL AND EXISTS (
                        SELECT 1 FROM private_conversations existing WHERE existing.id = NEW.id
                    ))
                  OR EXISTS (
                        SELECT 1 FROM private_conversations existing WHERE existing.public_id = NEW.public_id
                    )
                  OR EXISTS (
                        SELECT 1 FROM private_conversations existing
                        WHERE existing.participant_low_id = NEW.participant_low_id
                          AND existing.participant_high_id = NEW.participant_high_id
                    )
                BEGIN
                    SELECT RAISE(ABORT, 'private conversation conflicts cannot replace history');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER private_conversations_no_update
                BEFORE UPDATE ON private_conversations
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'private conversation identity and history are immutable');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER private_conversations_no_delete
                BEFORE DELETE ON private_conversations
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'private conversation history is permanent');
                END
            SQL);
        });
    }

    private function assertSqlite(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Canonical messaging schema is supported only on SQLite in this phase.');
        }
    }

    public function down(): void
    {
        throw new LogicException('Canonical conversation history is forward-only and cannot be dropped.');
    }
};

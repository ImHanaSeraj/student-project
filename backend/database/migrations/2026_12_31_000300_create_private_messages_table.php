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
            // Like private_conversations.public_id, UUID shape is model-generated in
            // this stage; the database checks presence and uniqueness only. Defer a
            // SQLite-specific UUID-format CHECK until raw SQL/API writes require it.
            DB::unprepared(<<<'SQL'
                CREATE TABLE private_messages (
                    id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL,
                    public_id CHAR(36) NOT NULL,
                    private_conversation_id INTEGER NOT NULL,
                    sender_user_id INTEGER NOT NULL,
                    body TEXT NOT NULL,
                    idempotency_key VARCHAR(128) NOT NULL,
                    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    CONSTRAINT private_messages_public_id_unique UNIQUE (public_id),
                    CONSTRAINT private_messages_idempotency_unique
                        UNIQUE (private_conversation_id, sender_user_id, idempotency_key),
                    CONSTRAINT private_messages_body_check CHECK (
                        length(body) BETWEEN 1 AND 20000
                        AND instr(CAST(body AS BLOB), X'00') = 0
                        AND length(trim(
                            body,
                            char(9) || char(10) || char(11) || char(12) || char(13) || char(32)
                            || char(133) || char(160) || char(5760)
                            || char(8192) || char(8193) || char(8194) || char(8195) || char(8196)
                            || char(8197) || char(8198) || char(8199) || char(8200) || char(8201) || char(8202)
                            || char(8232) || char(8233) || char(8239) || char(8287) || char(12288)
                        )) > 0
                    ),
                    CONSTRAINT private_messages_idempotency_key_check CHECK (
                        length(idempotency_key) BETWEEN 1 AND 128
                        AND instr(CAST(idempotency_key AS BLOB), X'00') = 0
                    ),
                    CONSTRAINT private_messages_conversation_fk
                        FOREIGN KEY (private_conversation_id) REFERENCES private_conversations(id) ON DELETE RESTRICT,
                    CONSTRAINT private_messages_sender_fk
                        FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE RESTRICT
                )
            SQL);

            DB::statement('CREATE INDEX private_messages_conversation_page_idx ON private_messages (private_conversation_id, created_at, id)');
            DB::statement('CREATE INDEX private_messages_sender_idx ON private_messages (sender_user_id, private_conversation_id, created_at)');

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER private_messages_member_insert_guard
                BEFORE INSERT ON private_messages
                FOR EACH ROW
                WHEN EXISTS (
                    SELECT 1
                    FROM private_conversations conversation
                    JOIN users sender ON sender.id = NEW.sender_user_id
                    WHERE conversation.id = NEW.private_conversation_id
                      AND NEW.sender_user_id NOT IN (conversation.participant_low_id, conversation.participant_high_id)
                )
                BEGIN
                    SELECT RAISE(ABORT, 'private message sender must be a thread participant');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER private_messages_conflict_insert_guard
                BEFORE INSERT ON private_messages
                FOR EACH ROW
                WHEN (NEW.id IS NOT NULL AND EXISTS (
                        SELECT 1 FROM private_messages existing WHERE existing.id = NEW.id
                    ))
                  OR EXISTS (
                        SELECT 1 FROM private_messages existing WHERE existing.public_id = NEW.public_id
                    )
                  OR EXISTS (
                        SELECT 1 FROM private_messages existing
                        WHERE existing.private_conversation_id = NEW.private_conversation_id
                          AND existing.sender_user_id = NEW.sender_user_id
                          AND existing.idempotency_key = NEW.idempotency_key
                    )
                BEGIN
                    SELECT RAISE(ABORT, 'private message conflicts cannot replace history');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER private_messages_no_update
                BEFORE UPDATE ON private_messages
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'private message history is immutable');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER private_messages_no_delete
                BEFORE DELETE ON private_messages
                FOR EACH ROW
                BEGIN
                    SELECT RAISE(ABORT, 'private message history is permanent');
                END
            SQL);
        });
    }

    public function down(): void
    {
        throw new LogicException('Canonical message history is forward-only and cannot be dropped.');
    }
};

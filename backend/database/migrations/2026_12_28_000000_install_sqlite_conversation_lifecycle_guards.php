<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use LogicException;
use RuntimeException;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException(
                'Conversation lifecycle guards are supported only on SQLite in this phase.',
            );
        }

        DB::transaction(function (): void {
            $invalidConversation = DB::selectOne(<<<'SQL'
                SELECT c.id
                FROM conversations c
                WHERE NOT (
                    (c.status = 'provisioning' AND c.opened_at IS NULL AND c.closed_at IS NULL)
                    OR (c.status = 'open' AND c.opened_at IS NOT NULL AND c.closed_at IS NULL)
                    OR (c.status = 'closed' AND c.closed_at IS NOT NULL AND c.close_reason IS NOT NULL)
                )
                LIMIT 1
            SQL);

            if ($invalidConversation !== null) {
                throw new RuntimeException(
                    "Cannot install SQLite lifecycle guards: conversation {$invalidConversation->id} has an invalid state. No data was changed.",
                );
            }

            $endedRelationshipWithWritableConversation = DB::selectOne(<<<'SQL'
                SELECT c.id
                FROM conversations c
                JOIN relationship_instances ri ON ri.id = c.relationship_instance_id
                WHERE ri.ended_at IS NOT NULL
                  AND c.status IN ('provisioning', 'open')
                LIMIT 1
            SQL);

            if ($endedRelationshipWithWritableConversation !== null) {
                throw new RuntimeException(
                    "Cannot install SQLite lifecycle guards: conversation {$endedRelationshipWithWritableConversation->id} is writable after its relationship ended. No data was changed.",
                );
            }

            // The migration is safe to re-apply during upgrade verification. All
            // DDL below runs transactionally and never rebuilds or rewrites rows.
            foreach ([
                'relationship_instances_close_conversations',
                'users_roles_reconcile_relationships',
                'conversations_reject_conflicting_insert',
                'conversations_identity_immutable',
                'conversations_lifecycle_authorization',
                'relationship_instances_lifecycle_authorization',
            ] as $trigger) {
                DB::unprepared("DROP TRIGGER IF EXISTS {$trigger}");
            }

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER conversations_reject_conflicting_insert
                BEFORE INSERT ON conversations
                FOR EACH ROW
                WHEN (NEW.id IS NOT NULL AND EXISTS (
                        SELECT 1 FROM conversations existing WHERE existing.id = NEW.id
                    ))
                  OR EXISTS (
                        SELECT 1 FROM conversations existing WHERE existing.public_id = NEW.public_id
                    )
                  OR EXISTS (
                        SELECT 1 FROM conversations existing
                        WHERE existing.relationship_instance_id = NEW.relationship_instance_id
                    )
                BEGIN
                    SELECT RAISE(ABORT, 'conversation identity/history cannot be replaced');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER conversations_identity_immutable
                BEFORE UPDATE OF id, public_id, relationship_instance_id ON conversations
                FOR EACH ROW
                WHEN NEW.id IS NOT OLD.id
                  OR NEW.public_id IS NOT OLD.public_id
                  OR NEW.relationship_instance_id IS NOT OLD.relationship_instance_id
                BEGIN
                    SELECT RAISE(ABORT, 'conversation identity is immutable');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER conversations_lifecycle_authorization
                BEFORE UPDATE OF status, opened_at, closed_at, close_reason ON conversations
                FOR EACH ROW
                WHEN (
                    NEW.status IS NOT OLD.status
                    OR NEW.opened_at IS NOT OLD.opened_at
                    OR NEW.closed_at IS NOT OLD.closed_at
                    OR NEW.close_reason IS NOT OLD.close_reason
                )
                  AND app_conversation_lifecycle_authorized() <> 1
                BEGIN
                    SELECT RAISE(ABORT, 'conversation lifecycle writes require the authorized application service');
                END
            SQL);

            DB::unprepared(<<<'SQL'
                CREATE TRIGGER relationship_instances_lifecycle_authorization
                BEFORE UPDATE OF ended_at ON relationship_instances
                FOR EACH ROW
                WHEN OLD.ended_at IS NULL
                  AND NEW.ended_at IS NOT NULL
                  AND app_conversation_lifecycle_authorized() <> 1
                BEGIN
                    SELECT RAISE(ABORT, 'relationship lifecycle writes require the authorized application service');
                END
            SQL);
        });
    }

    /** Lifecycle guards are forward-only; removing them would reopen raw SQL write paths. */
    public function down(): void
    {
        throw new LogicException('SQLite conversation lifecycle guards are permanent and cannot be rolled back.');
    }
};

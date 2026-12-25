<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ALLOWED_RELATIONSHIP_TYPES = "'student_supervisor', 'student_department_head', 'supervisor_department_head', 'industry_liaison_supervisor', 'industry_liaison_department_head'";

    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new \RuntimeException(
                'Internal messaging lifecycle schema is supported only on SQLite in this phase.',
            );
        }

        Schema::create('conversations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique('conversations_public_id_unique');
            $table->foreignId('relationship_instance_id');
            $table->string('status', 20)->default('provisioning');
            $table->timestamp('opened_at')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->string('close_reason', 100)->nullable();
            $table->timestamps();

            $table->unique('relationship_instance_id', 'conversations_relationship_instance_unique');
            $table->foreign('relationship_instance_id', 'conversations_relationship_instance_fk')
                ->references('id')->on('relationship_instances')->restrictOnDelete();
        });

        Schema::create('conversation_members', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('conversation_id');
            $table->unsignedTinyInteger('slot');
            $table->foreignId('user_id');
            $table->timestamp('joined_at');
            $table->timestamps();

            $table->unique(['conversation_id', 'slot'], 'conversation_members_conversation_slot_unique');
            $table->unique(['conversation_id', 'user_id'], 'conversation_members_conversation_user_unique');
            $table->index(['user_id', 'conversation_id'], 'conversation_members_user_conversation_idx');
            $table->foreign('conversation_id', 'conversation_members_conversation_fk')
                ->references('id')->on('conversations')->restrictOnDelete();
            $table->foreign('user_id', 'conversation_members_user_fk')
                ->references('id')->on('users')->restrictOnDelete();
        });

        Schema::create('messages', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique('messages_public_id_unique');
            $table->foreignId('conversation_id');
            $table->foreignId('sender_user_id');
            $table->text('body')->nullable();
            $table->string('idempotency_key', 128)->nullable();
            $table->timestamps();

            $table->unique(
                ['conversation_id', 'sender_user_id', 'idempotency_key'],
                'messages_conversation_sender_idempotency_unique',
            );
            $table->unique(
                ['id', 'conversation_id', 'sender_user_id'],
                'messages_attachment_owner_unique',
            );
            $table->index(['conversation_id', 'created_at', 'id'], 'messages_conversation_page_idx');
            $table->foreign('conversation_id', 'messages_conversation_fk')
                ->references('id')->on('conversations')->restrictOnDelete();
            $table->foreign('sender_user_id', 'messages_sender_user_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign(
                ['conversation_id', 'sender_user_id'],
                'messages_sender_member_fk',
            )->references(['conversation_id', 'user_id'])
                ->on('conversation_members')->restrictOnDelete();
        });

        Schema::create('message_attachments', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique('message_attachments_public_id_unique');
            $table->foreignId('message_id');
            $table->foreignId('conversation_id');
            $table->foreignId('owner_user_id');
            $table->string('storage_disk', 40);
            $table->string('storage_key', 512);
            $table->string('original_name', 255);
            $table->string('detected_mime_type', 127);
            $table->string('extension', 16);
            $table->unsignedBigInteger('byte_size');
            $table->char('sha256', 64)->nullable();
            $table->string('scan_status', 20)->default('pending');
            $table->timestamps();

            $table->unique(['storage_disk', 'storage_key'], 'message_attachments_storage_key_unique');
            $table->index(['message_id', 'id'], 'message_attachments_message_idx');
            $table->foreign('message_id', 'message_attachments_message_fk')
                ->references('id')->on('messages')->restrictOnDelete();
            $table->foreign('conversation_id', 'message_attachments_conversation_fk')
                ->references('id')->on('conversations')->restrictOnDelete();
            $table->foreign('owner_user_id', 'message_attachments_owner_user_fk')
                ->references('id')->on('users')->restrictOnDelete();
            $table->foreign(
                ['message_id', 'conversation_id', 'owner_user_id'],
                'message_attachments_message_owner_fk',
            )->references(['id', 'conversation_id', 'sender_user_id'])
                ->on('messages')->restrictOnDelete();
            $table->foreign(
                ['conversation_id', 'owner_user_id'],
                'message_attachments_member_owner_fk',
            )->references(['conversation_id', 'user_id'])
                ->on('conversation_members')->restrictOnDelete();
        });

        $this->createSqliteCheckTriggers();
        $this->createSqliteTriggers();
    }

    /**
     * Laravel 13's Blueprint has no CHECK clause API. SQLite cannot add a CHECK
     * constraint to an existing table, so install equivalent write guards after
     * table creation. Keep the predicates identical to the former CHECK clauses.
     */
    private function createSqliteCheckTriggers(): void
    {
        $conversationState = <<<SQL
            (NEW.status = 'provisioning' AND NEW.opened_at IS NULL AND NEW.closed_at IS NULL)
            OR (NEW.status = 'open' AND NEW.opened_at IS NOT NULL AND NEW.closed_at IS NULL)
            OR (NEW.status = 'closed' AND NEW.closed_at IS NOT NULL AND NEW.close_reason IS NOT NULL)
        SQL;
        // Set opened_at only when provisioning becomes open; preserve it through
        // open -> closed, keep it NULL for provisioning -> closed, and freeze it
        // once open/closed so later direct updates cannot rewrite the history.
        $openedAtTransitionInvariant = <<<SQL
            (OLD.status IN ('open', 'closed') AND NEW.opened_at IS NOT OLD.opened_at)
            OR (OLD.status = 'provisioning' AND NEW.status = 'closed' AND NEW.opened_at IS NOT NULL)
        SQL;

        DB::unprepared(<<<SQL
            CREATE TRIGGER conversations_check_constraints_insert
            BEFORE INSERT ON conversations
            FOR EACH ROW
            WHEN NOT ({$conversationState})
            BEGIN
                SELECT RAISE(ABORT, 'conversations status/timestamps check failed');
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER conversations_check_constraints_update
            BEFORE UPDATE OF status, opened_at, closed_at, close_reason ON conversations
            FOR EACH ROW
            WHEN NOT ({$conversationState})
              OR ({$openedAtTransitionInvariant})
            BEGIN
                SELECT RAISE(ABORT, 'conversations status/timestamps check failed');
            END
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER conversation_members_slot_check_insert
            BEFORE INSERT ON conversation_members
            FOR EACH ROW
            WHEN NEW.slot NOT IN (1, 2)
            BEGIN
                SELECT RAISE(ABORT, 'conversation_members slot check failed');
            END
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER conversation_members_slot_check_update
            BEFORE UPDATE OF slot ON conversation_members
            FOR EACH ROW
            WHEN NEW.slot NOT IN (1, 2)
            BEGIN
                SELECT RAISE(ABORT, 'conversation_members slot check failed');
            END
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER messages_body_length_check_insert
            BEFORE INSERT ON messages
            FOR EACH ROW
            WHEN NEW.body IS NOT NULL AND length(NEW.body) > 20000
            BEGIN
                SELECT RAISE(ABORT, 'messages body length check failed');
            END
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER messages_body_length_check_update
            BEFORE UPDATE OF body ON messages
            FOR EACH ROW
            WHEN NEW.body IS NOT NULL AND length(NEW.body) > 20000
            BEGIN
                SELECT RAISE(ABORT, 'messages body length check failed');
            END
        SQL);

        $attachmentChecks = "NEW.byte_size <= 0 OR NEW.scan_status NOT IN ('pending', 'clean', 'rejected')";
        DB::unprepared(<<<SQL
            CREATE TRIGGER message_attachments_check_constraints_insert
            BEFORE INSERT ON message_attachments
            FOR EACH ROW
            WHEN {$attachmentChecks}
            BEGIN
                SELECT RAISE(ABORT, 'message_attachments checks failed');
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER message_attachments_check_constraints_update
            BEFORE UPDATE OF byte_size, scan_status ON message_attachments
            FOR EACH ROW
            WHEN {$attachmentChecks}
            BEGIN
                SELECT RAISE(ABORT, 'message_attachments checks failed');
            END
        SQL);
    }

    private function createSqliteTriggers(): void
    {
        $allowedTypes = self::ALLOWED_RELATIONSHIP_TYPES;
        $roleCompatibility = $this->sqliteRelationshipRolePredicate();
        $conversationRoleCompatibility = $this->sqliteRelationshipRolePredicate(
            'ri.relationship_type',
            'ri.participant_low_id',
            'ri.participant_high_id',
        );
        // SQLite trigger bodies do not accept an UPDATE target alias; this predicate uses
        // the table-qualified columns from the unaliased UPDATE below.
        $storedRelationshipRoleCompatibility = $this->sqliteRelationshipRolePredicate(
            'relationship_instances.relationship_type',
            'relationship_instances.participant_low_id',
            'relationship_instances.participant_high_id',
        );

        // User::roleNames() treats NULL and an empty array as legacy-role fallback,
        // and a nonempty array as authoritative. Keep the persisted JSON shape
        // constrained so the SQL predicate has the same input domain.
        DB::unprepared(<<<SQL
            CREATE TRIGGER users_roles_validate_insert
            BEFORE INSERT ON users
            FOR EACH ROW
            WHEN NEW.roles IS NOT NULL AND (
                json_valid(NEW.roles) = 0
                OR json_type(NEW.roles) <> 'array'
            )
            BEGIN
                SELECT RAISE(ABORT, 'users.roles must be NULL or a valid JSON array');
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER users_roles_validate_update
            BEFORE UPDATE OF roles ON users
            FOR EACH ROW
            WHEN NEW.roles IS NOT NULL AND (
                json_valid(NEW.roles) = 0
                OR json_type(NEW.roles) <> 'array'
            )
            BEGIN
                SELECT RAISE(ABORT, 'users.roles must be NULL or a valid JSON array');
            END
        SQL);

        // SQLite triggers are row-level: this reconciles each changed user against
        // the current rowset, not the eventual result of a multi-row UPDATE. Batch
        // role changes must run in a Laravel transaction using staged union role
        // arrays, then finalize users individually and reconcile the final state.
        // This covers only role/type compatibility; proposal, group, referral and
        // source-resolution rules remain owned by RelationshipResolver/Service.
        DB::unprepared(<<<SQL
            CREATE TRIGGER users_roles_reconcile_relationships
            AFTER UPDATE OF role, roles ON users
            FOR EACH ROW
            WHEN NEW.role IS NOT OLD.role OR NEW.roles IS NOT OLD.roles
            BEGIN
                UPDATE relationship_instances
                SET ended_at = CURRENT_TIMESTAMP,
                    end_reason = 'role_incompatible',
                    updated_at = CURRENT_TIMESTAMP
                WHERE relationship_instances.ended_at IS NULL
                  AND (relationship_instances.participant_low_id = NEW.id
                    OR relationship_instances.participant_high_id = NEW.id)
                  AND NOT ({$storedRelationshipRoleCompatibility});
            END
        SQL);

        $relationshipValidation = <<<SQL
            SELECT CASE WHEN NEW.relationship_type NOT IN ({$allowedTypes})
                THEN RAISE(ABORT, 'relationship type is not allowed') END;
            SELECT CASE WHEN NEW.participant_low_id >= NEW.participant_high_id
                THEN RAISE(ABORT, 'relationship participants must be distinct and sorted') END;
            SELECT CASE WHEN NOT ({$roleCompatibility})
                THEN RAISE(ABORT, 'relationship type does not match participant roles') END;
        SQL;

        // SQLite can enforce the static type allowlist and the current role pair.
        // Proposal ownership, legacy/canonical group resolution, managed liaison
        // scope, referral history and episode semantics remain RelationshipResolver
        // predicates; RelationshipLifecycleService is their authoritative writer.
        // Direct SQL is not a supported relationship-creation path: these triggers
        // cannot safely duplicate the complete resolver predicate across all sources.
        DB::unprepared(<<<SQL
            CREATE TRIGGER relationship_instances_validate_insert
            BEFORE INSERT ON relationship_instances
            FOR EACH ROW
            BEGIN
                {$relationshipValidation}
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER relationship_instances_validate_update
            BEFORE UPDATE OF relationship_type, participant_low_id, participant_high_id ON relationship_instances
            FOR EACH ROW
            WHEN NEW.relationship_type IS NOT OLD.relationship_type
              OR NEW.participant_low_id IS NOT OLD.participant_low_id
              OR NEW.participant_high_id IS NOT OLD.participant_high_id
            BEGIN
                {$relationshipValidation}
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER relationship_instances_lock_conversation_identity
            BEFORE UPDATE OF id, relationship_type, participant_low_id, participant_high_id,
                proposal_id, academic_group_id, referral_event_id, source_key,
                episode_number, started_at, source_snapshot ON relationship_instances
            FOR EACH ROW
            WHEN EXISTS (
                SELECT 1 FROM conversations c WHERE c.relationship_instance_id = OLD.id
            ) AND (
                NEW.id IS NOT OLD.id
                OR NEW.relationship_type IS NOT OLD.relationship_type
                OR NEW.participant_low_id IS NOT OLD.participant_low_id
                OR NEW.participant_high_id IS NOT OLD.participant_high_id
                OR NEW.proposal_id IS NOT OLD.proposal_id
                OR NEW.academic_group_id IS NOT OLD.academic_group_id
                OR NEW.referral_event_id IS NOT OLD.referral_event_id
                OR NEW.source_key IS NOT OLD.source_key
                OR NEW.episode_number IS NOT OLD.episode_number
                OR NEW.started_at IS NOT OLD.started_at
                OR NEW.source_snapshot IS NOT OLD.source_snapshot
            )
            BEGIN
                SELECT RAISE(ABORT, 'relationship identity is immutable after conversation creation');
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER relationship_instances_no_reopen
            BEFORE UPDATE OF ended_at ON relationship_instances
            FOR EACH ROW
            WHEN OLD.ended_at IS NOT NULL AND NEW.ended_at IS NULL
            BEGIN
                SELECT RAISE(ABORT, 'ended relationship instances cannot be reopened');
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER relationship_instances_no_delete
            BEFORE DELETE ON relationship_instances
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'relationship instance history is permanent');
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER conversations_validate_insert
            BEFORE INSERT ON conversations
            FOR EACH ROW
            BEGIN
                SELECT CASE WHEN NEW.status <> 'provisioning'
                    THEN RAISE(ABORT, 'conversation must start in provisioning state') END;
                SELECT CASE WHEN NOT EXISTS (
                    SELECT 1 FROM relationship_instances ri
                    WHERE ri.id = NEW.relationship_instance_id
                      AND ri.ended_at IS NULL
                      AND ri.participant_low_id < ri.participant_high_id
                      AND ri.relationship_type IN ({$allowedTypes})
                      AND ({$conversationRoleCompatibility})
                ) THEN RAISE(ABORT, 'conversation requires an open allowed relationship instance') END;
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER conversations_validate_status_transition
            BEFORE UPDATE OF status ON conversations
            FOR EACH ROW
            WHEN NEW.status <> OLD.status
            BEGIN
                SELECT CASE WHEN OLD.status = 'closed'
                    THEN RAISE(ABORT, 'closed conversations cannot be reopened') END;
                SELECT CASE WHEN OLD.status = 'open' AND NEW.status <> 'closed'
                    THEN RAISE(ABORT, 'open conversations can only be closed') END;
                SELECT CASE WHEN OLD.status = 'provisioning' AND NEW.status NOT IN ('open', 'closed')
                    THEN RAISE(ABORT, 'provisioning conversations can only be opened or closed') END;
                SELECT CASE WHEN OLD.status = 'provisioning' AND NEW.status = 'open' AND (
                    (SELECT COUNT(*) FROM conversation_members cm WHERE cm.conversation_id = OLD.id) <> 2
                    OR NOT EXISTS (
                        SELECT 1 FROM conversation_members cm
                        WHERE cm.conversation_id = OLD.id AND cm.slot = 1
                    )
                    OR NOT EXISTS (
                        SELECT 1 FROM conversation_members cm
                        WHERE cm.conversation_id = OLD.id AND cm.slot = 2
                    )
                    OR NOT EXISTS (
                        SELECT 1
                        FROM conversation_members cm
                        JOIN relationship_instances ri ON ri.id = NEW.relationship_instance_id
                        WHERE cm.conversation_id = OLD.id
                          AND cm.slot = 1
                          AND cm.user_id = ri.participant_low_id
                    )
                    OR NOT EXISTS (
                        SELECT 1
                        FROM conversation_members cm
                        JOIN relationship_instances ri ON ri.id = NEW.relationship_instance_id
                        WHERE cm.conversation_id = OLD.id
                          AND cm.slot = 2
                          AND cm.user_id = ri.participant_high_id
                    )
                    OR NOT EXISTS (
                        SELECT 1 FROM relationship_instances ri
                        WHERE ri.id = NEW.relationship_instance_id
                          AND ri.ended_at IS NULL
                          AND ri.relationship_type IN ({$allowedTypes})
                          AND ({$conversationRoleCompatibility})
                    )
                ) THEN RAISE(ABORT, 'opening requires exactly two members and an open allowed relationship') END;
                SELECT CASE WHEN OLD.status IN ('provisioning', 'open') AND NEW.status = 'closed'
                    AND (NEW.closed_at IS NULL OR NEW.close_reason IS NULL OR trim(NEW.close_reason) = '')
                    THEN RAISE(ABORT, 'closing a conversation requires a timestamp and reason') END;
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER conversations_relationship_immutable
            BEFORE UPDATE OF relationship_instance_id ON conversations
            FOR EACH ROW
            WHEN NEW.relationship_instance_id <> OLD.relationship_instance_id
            BEGIN
                SELECT RAISE(ABORT, 'conversation relationship instance is immutable');
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER conversations_no_delete
            BEFORE DELETE ON conversations
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'conversation history is permanent');
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER conversation_members_validate_insert
            BEFORE INSERT ON conversation_members
            FOR EACH ROW
            BEGIN
                SELECT CASE WHEN NOT EXISTS (
                    SELECT 1 FROM conversations c
                    JOIN relationship_instances ri ON ri.id = c.relationship_instance_id
                    WHERE c.id = NEW.conversation_id
                      AND c.status = 'provisioning'
                      AND ri.ended_at IS NULL
                      AND ri.relationship_type IN ({$allowedTypes})
                      AND ({$conversationRoleCompatibility})
                      AND ((NEW.slot = 1 AND NEW.user_id = ri.participant_low_id)
                        OR (NEW.slot = 2 AND NEW.user_id = ri.participant_high_id))
                ) THEN RAISE(ABORT, 'member must occupy the matching relationship participant slot') END;
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER conversation_members_no_update
            BEFORE UPDATE ON conversation_members
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'conversation membership is immutable');
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER conversation_members_no_delete
            BEFORE DELETE ON conversation_members
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'conversation membership history is permanent');
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER messages_validate_insert
            BEFORE INSERT ON messages
            FOR EACH ROW
            BEGIN
                SELECT CASE WHEN NOT EXISTS (
                    SELECT 1 FROM conversations c
                    JOIN relationship_instances ri ON ri.id = c.relationship_instance_id
                    JOIN conversation_members cm
                      ON cm.conversation_id = c.id AND cm.user_id = NEW.sender_user_id
                    WHERE c.id = NEW.conversation_id
                      AND c.status = 'open'
                      AND ri.ended_at IS NULL
                      AND ri.relationship_type IN ({$allowedTypes})
                      AND ({$conversationRoleCompatibility})
                ) THEN RAISE(ABORT, 'only an active member can send in an open valid conversation') END;
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER messages_no_update
            BEFORE UPDATE ON messages
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'message history is immutable');
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER messages_no_delete
            BEFORE DELETE ON messages
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'message history is permanent');
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER message_attachments_validate_insert
            BEFORE INSERT ON message_attachments
            FOR EACH ROW
            BEGIN
                SELECT CASE WHEN NOT EXISTS (
                    SELECT 1 FROM messages m
                    JOIN conversations c ON c.id = m.conversation_id
                    JOIN relationship_instances ri ON ri.id = c.relationship_instance_id
                    JOIN conversation_members cm
                      ON cm.conversation_id = c.id AND cm.user_id = m.sender_user_id
                    WHERE m.id = NEW.message_id
                      AND m.conversation_id = NEW.conversation_id
                      AND m.sender_user_id = NEW.owner_user_id
                      AND c.status = 'open'
                      AND ri.ended_at IS NULL
                      AND ri.relationship_type IN ({$allowedTypes})
                      AND ({$conversationRoleCompatibility})
                ) THEN RAISE(ABORT, 'attachment must belong to the authorized sender in an open conversation') END;
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER message_attachments_protect_metadata
            BEFORE UPDATE ON message_attachments
            FOR EACH ROW
            WHEN NEW.id <> OLD.id
              OR NEW.message_id <> OLD.message_id
              OR NEW.conversation_id <> OLD.conversation_id
              OR NEW.owner_user_id <> OLD.owner_user_id
              OR NEW.storage_disk <> OLD.storage_disk
              OR NEW.storage_key <> OLD.storage_key
              OR NEW.original_name <> OLD.original_name
              OR NEW.detected_mime_type <> OLD.detected_mime_type
              OR NEW.extension <> OLD.extension
              OR NEW.byte_size <> OLD.byte_size
              OR NEW.sha256 IS NOT OLD.sha256
              OR NEW.public_id <> OLD.public_id
              OR NEW.created_at IS NOT OLD.created_at
              OR (NEW.scan_status <> OLD.scan_status AND NOT (OLD.scan_status = 'pending' AND NEW.scan_status IN ('clean', 'rejected')))
            BEGIN
                SELECT RAISE(ABORT, 'attachment metadata is immutable except for its initial scan result');
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER message_attachments_no_delete
            BEFORE DELETE ON message_attachments
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'attachment history is permanent');
            END
        SQL);

        DB::unprepared(<<<SQL
            CREATE TRIGGER relationship_instances_close_conversations
            AFTER UPDATE OF ended_at ON relationship_instances
            FOR EACH ROW
            WHEN OLD.ended_at IS NULL AND NEW.ended_at IS NOT NULL
            BEGIN
                UPDATE conversations
                SET status = 'closed',
                    closed_at = NEW.ended_at,
                    close_reason = COALESCE(NULLIF(trim(NEW.end_reason), ''), 'relationship_ended'),
                    updated_at = NEW.updated_at
                WHERE relationship_instance_id = NEW.id AND status IN ('provisioning', 'open');
            END
        SQL);
    }

    private function sqliteRelationshipRolePredicate(
        string $typeExpression = 'NEW.relationship_type',
        string $lowIdExpression = 'NEW.participant_low_id',
        string $highIdExpression = 'NEW.participant_high_id',
    ): string
    {
        $rolePairs = [
            'student_supervisor' => ['student', 'supervisor'],
            'student_department_head' => ['student', 'department_head'],
            'supervisor_department_head' => ['supervisor', 'department_head'],
            'industry_liaison_supervisor' => ['industry_liaison', 'supervisor'],
            'industry_liaison_department_head' => ['industry_liaison', 'department_head'],
        ];
        $conditions = [];

        foreach ($rolePairs as $type => [$firstRole, $secondRole]) {
            $lowHasFirst = $this->sqliteUserHasRole($lowIdExpression, $firstRole);
            $highHasSecond = $this->sqliteUserHasRole($highIdExpression, $secondRole);
            $highHasFirst = $this->sqliteUserHasRole($highIdExpression, $firstRole);
            $lowHasSecond = $this->sqliteUserHasRole($lowIdExpression, $secondRole);

            $conditions[] = "({$typeExpression} = '{$type}' AND (({$lowHasFirst} AND {$highHasSecond}) OR ({$highHasFirst} AND {$lowHasSecond})))";
        }

        return implode("\n                OR ", $conditions);
    }

    /** Match User::roleNames(): use a nonempty JSON role array, otherwise legacy role. */
    private function sqliteUserHasRole(string $userIdExpression, string $role): string
    {
        return <<<SQL
            EXISTS (
                SELECT 1 FROM users u
                WHERE u.id = {$userIdExpression}
                  AND CASE
                    WHEN u.roles IS NULL THEN u.role = '{$role}'
                    WHEN json_valid(u.roles) = 0 THEN u.role = '{$role}'
                    WHEN json_type(u.roles) <> 'array' THEN u.role = '{$role}'
                    WHEN json_array_length(u.roles) = 0 THEN u.role = '{$role}'
                    ELSE EXISTS (
                        SELECT 1 FROM json_each(u.roles) role_entry
                        WHERE role_entry.value = '{$role}'
                    )
                  END
            )
        SQL;
    }

    /**
     * Messaging history is permanent. This migration is intentionally forward-only.
     */
    public function down(): void
    {
        throw new LogicException('Conversation and message history is permanent and cannot be dropped.');
    }
};

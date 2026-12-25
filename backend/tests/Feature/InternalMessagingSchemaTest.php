<?php

namespace Tests\Feature;

use App\Models\AcademicGroup;
use App\Models\Conversation;
use App\Models\ConversationMember;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\Proposal;
use App\Models\RelationshipInstance;
use App\Models\User;
use App\Services\Messaging\ConversationLifecycleService;
use App\Services\Messaging\MessageAttachmentScanResult;
use App\Services\Messaging\MessageAttachmentScanService;
use App\Services\Messaging\RelationshipLifecycleService;
use App\Services\Messaging\RelationshipResolver;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use LogicException;
use Tests\TestCase;

class InternalMessagingSchemaTest extends TestCase
{
    use RefreshDatabase;

    private array $originalDatabaseEnvironment = [];

    protected function setUp(): void
    {
        $this->forceIsolatedSqliteEnvironment();
        parent::setUp();

        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertTrue(in_array(config('database.connections.sqlite.url'), [null, ''], true));
    }

    protected function beforeRefreshingDatabase(): void
    {
        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'database.connections.sqlite.url' => null,
        ]);
        DB::purge('sqlite');
    }

    protected function tearDown(): void
    {
        try {
            parent::tearDown();
        } finally {
            $this->restoreDatabaseEnvironment();
        }
    }

    public function test_schema_foreign_keys_and_sqlite_triggers_are_present_and_restrict_deletes(): void
    {
        foreach ([
            'conversations',
            'conversation_members',
            'messages',
            'message_attachments',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "Missing {$table} table.");
        }
        $this->assertFalse(Schema::hasTable('conversation_participants'));
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);

        foreach (['conversations', 'conversation_members', 'messages', 'message_attachments'] as $table) {
            $foreignKeys = DB::select("PRAGMA foreign_key_list('{$table}')");
            $this->assertNotEmpty($foreignKeys, "{$table} must have foreign keys.");
            foreach ($foreignKeys as $foreignKey) {
                $this->assertSame('RESTRICT', strtoupper($foreignKey->on_delete));
                $this->assertNotSame('CASCADE', strtoupper($foreignKey->on_delete));
            }
        }

        $triggers = collect(DB::select("SELECT name FROM sqlite_master WHERE type = 'trigger'"))
            ->pluck('name')->all();
        foreach ([
            'conversations_check_constraints_insert',
            'conversations_check_constraints_update',
            'conversation_members_slot_check_insert',
            'conversation_members_slot_check_update',
            'messages_body_length_check_insert',
            'messages_body_length_check_update',
            'message_attachments_check_constraints_insert',
            'message_attachments_check_constraints_update',
            'conversations_reject_conflicting_insert',
            'conversations_identity_immutable',
            'conversations_lifecycle_authorization',
            'conversations_lifecycle_insert_authorization',
            'conversation_members_lifecycle_insert_authorization',
            'relationship_instances_lifecycle_authorization',
            'relationship_instances_validate_insert',
            'relationship_instances_validate_update',
            'relationship_instances_lock_conversation_identity',
            'relationship_instances_no_reopen',
            'relationship_instances_no_delete',
            'conversations_validate_insert',
            'conversations_validate_status_transition',
            'conversation_members_validate_insert',
            'conversation_members_no_update',
            'conversation_members_no_delete',
            'messages_validate_insert',
            'messages_no_delete',
            'messages_conflict_insert_guard',
            'message_attachments_validate_insert',
            'message_attachments_no_delete',
            'message_attachments_conflict_insert_guard',
            'message_attachments_pending_insert_guard',
            'message_attachments_scan_result_authorization',
            'message_attachments_metadata_insert_guard',
            'users_roles_validate_insert',
            'users_roles_validate_update',
        ] as $trigger) {
            $this->assertContains($trigger, $triggers, "Missing SQLite trigger {$trigger}.");
        }
        $this->assertNotContains('relationship_instances_close_conversations', $triggers);
        $this->assertNotContains('users_roles_reconcile_relationships', $triggers);
    }

    public function test_sqlite_check_trigger_replacements_reject_invalid_state_and_payloads(): void
    {
        [$relationship, $student] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);

        try {
            DB::table('conversations')->where('id', $conversation->id)->update(['opened_at' => null]);
            $this->fail('An open conversation must retain its opened_at timestamp.');
        } catch (QueryException) {
            $this->assertNotNull($conversation->fresh()->opened_at);
            $this->assertSame(Conversation::STATUS_OPEN, $conversation->fresh()->status);
        }

        try {
            DB::table('messages')->insert(array_replace(
                $this->messageRow($conversation, $student),
                ['body' => str_repeat('x', 20001)],
            ));
            $this->fail('A message body longer than 20000 characters must be rejected.');
        } catch (QueryException) {
            $this->assertDatabaseCount('messages', 0);
        }

        $message = Message::query()->create([
            'conversation_id' => $conversation->id,
            'sender_user_id' => $student->id,
            'body' => 'Valid body for attachment check coverage.',
            'idempotency_key' => (string) Str::uuid(),
        ]);

        foreach ([
            ['byte_size' => 0],
            ['scan_status' => 'unknown'],
        ] as $invalidAttachmentValues) {
            try {
                DB::table('message_attachments')->insert(
                    array_replace($this->attachmentRow($message, $student), $invalidAttachmentValues),
                );
                $this->fail('Invalid attachment byte_size or scan_status must be rejected.');
            } catch (QueryException) {
                $this->assertDatabaseCount('message_attachments', 0);
            }
        }
    }

    public function test_open_conversation_cannot_close_with_missing_or_changed_opened_at(): void
    {
        [$relationship] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $originalOpenedAt = $conversation->opened_at;

        foreach ([
            ['opened_at' => null],
            ['opened_at' => now()->addSecond()],
        ] as $openedAtChange) {
            try {
                DB::table('conversations')->where('id', $conversation->id)->update(array_merge(
                    [
                        'status' => Conversation::STATUS_CLOSED,
                        'closed_at' => now(),
                        'close_reason' => 'manual_close',
                    ],
                    $openedAtChange,
                ));
                $this->fail('Closing an open conversation cannot clear or change its original opened_at.');
            } catch (QueryException) {
                $this->assertSame(Conversation::STATUS_OPEN, $conversation->fresh()->status);
                $this->assertEquals($originalOpenedAt, $conversation->fresh()->opened_at);
            }
        }
    }

    public function test_open_conversation_can_close_when_original_opened_at_is_preserved(): void
    {
        [$relationship] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $originalOpenedAt = $conversation->opened_at;

        $closedAt = now();
        $closedConversation = app(ConversationLifecycleService::class)->closeConversation(
            $conversation,
            $closedAt,
            'manual_close',
        );
        $this->assertSame(Conversation::STATUS_CLOSED, $closedConversation->status);
        $this->assertEquals($originalOpenedAt, $closedConversation->opened_at);
        $this->assertNotNull($closedConversation->closed_at);

        try {
            DB::table('conversations')->where('id', $conversation->id)->update(['opened_at' => null]);
            $this->fail('A closed conversation cannot clear its original opened_at.');
        } catch (QueryException) {
            $this->assertEquals($originalOpenedAt, $conversation->fresh()->opened_at);
        }
    }

    public function test_provisioning_conversation_can_close_with_null_opened_at_and_cannot_forge_one(): void
    {
        [$relationship] = $this->studentSupervisorRelationshipWithoutConversation();
        $now = now();
        $conversationId = $this->insertProvisioningConversation($relationship);

        $closedConversation = app(ConversationLifecycleService::class)->closeConversation(
            $conversationId,
            $now,
            'provisioning_cancelled',
        );
        $this->assertSame(Conversation::STATUS_CLOSED, $closedConversation->status);
        $this->assertNull($closedConversation->opened_at);
        $this->assertNotNull($closedConversation->closed_at);

        try {
            DB::table('conversations')->where('id', $conversationId)->update(['opened_at' => now()]);
            $this->fail('A provisioning-closed conversation cannot acquire a fabricated opened_at.');
        } catch (QueryException) {
            $this->assertNull(DB::table('conversations')->where('id', $conversationId)->value('opened_at'));
        }
    }

    public function test_closed_conversation_rejects_replacing_opened_at_with_another_non_null_timestamp(): void
    {
        [$relationship] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $originalOpenedAt = $conversation->opened_at;
        $closed = app(ConversationLifecycleService::class)->closeConversation(
            $conversation,
            now(),
            'manual_close',
        );

        $this->assertSame(Conversation::STATUS_CLOSED, $closed->status);
        $this->assertNotNull($originalOpenedAt);

        try {
            DB::table('conversations')->where('id', $conversation->id)->update([
                'opened_at' => now()->addDay(),
            ]);
            $this->fail('A closed conversation cannot replace opened_at with another non-null timestamp.');
        } catch (QueryException) {
            $this->assertEquals($originalOpenedAt, $conversation->fresh()->opened_at);
        }
    }

    public function test_sql_direct_cannot_open_or_close_even_with_current_timestamp(): void
    {
        [$seedRelationship] = $this->studentSupervisorRelationship();
        $seedConversation = Conversation::createForRelationship($seedRelationship);

        [$relationship, $student, $supervisor] = $this->studentSupervisorRelationshipWithoutConversation();
        $provisioningId = $this->insertProvisioningConversation($relationship, [$student, $supervisor]);

        foreach ([DB::raw('CURRENT_TIMESTAMP'), now()->subYears(5)] as $candidateOpenedAt) {
            try {
                DB::table('conversations')->where('id', $provisioningId)->update([
                    'status' => Conversation::STATUS_OPEN,
                    'opened_at' => $candidateOpenedAt,
                ]);
                $this->fail('Raw SQL cannot open a conversation with an arbitrary timestamp.');
            } catch (QueryException $exception) {
                $this->assertStringContainsString('authorized application service', $exception->getMessage());
                $this->assertDatabaseHas('conversations', [
                    'id' => $provisioningId,
                    'status' => Conversation::STATUS_PROVISIONING,
                    'opened_at' => null,
                ]);
            }
        }

        try {
            DB::table('conversations')->where('id', $provisioningId)->update([
                'status' => Conversation::STATUS_CLOSED,
                'closed_at' => DB::raw('CURRENT_TIMESTAMP'),
                'close_reason' => 'raw_sql_provisioning_close',
            ]);
            $this->fail('Raw SQL cannot close a provisioning conversation.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('authorized application service', $exception->getMessage());
            $this->assertSame(
                Conversation::STATUS_PROVISIONING,
                DB::table('conversations')->where('id', $provisioningId)->value('status'),
            );
        }

        try {
            DB::table('conversations')->where('id', $seedConversation->id)->update([
                'status' => Conversation::STATUS_CLOSED,
                'closed_at' => DB::raw('CURRENT_TIMESTAMP'),
                'close_reason' => 'raw_sql_close',
            ]);
            $this->fail('Raw SQL cannot close a conversation, even with CURRENT_TIMESTAMP.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('authorized application service', $exception->getMessage());
            $this->assertSame(Conversation::STATUS_OPEN, $seedConversation->fresh()->status);
        }

        try {
            DB::table('relationship_instances')->where('id', $relationship->id)->update([
                'ended_at' => DB::raw('CURRENT_TIMESTAMP'),
                'end_reason' => 'raw_sql_end',
            ]);
            $this->fail('Raw SQL cannot end a relationship outside the lifecycle service.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('authorized application service', $exception->getMessage());
            $this->assertNull($relationship->fresh()->ended_at);
        }
    }

    public function test_replace_upsert_and_identity_updates_cannot_rewrite_conversation_history(): void
    {
        [$firstRelationship] = $this->studentSupervisorRelationshipWithoutConversation();
        [$secondRelationship] = $this->studentSupervisorRelationshipWithoutConversation();
        $firstId = $this->insertProvisioningConversation($firstRelationship);
        $secondId = $this->insertProvisioningConversation($secondRelationship);
        app(ConversationLifecycleService::class)->closeConversation($secondId, now(), 'register_sqlite_capability');
        $first = DB::table('conversations')->where('id', $firstId)->first();
        $second = DB::table('conversations')->where('id', $secondId)->first();
        $originalRecursiveTriggers = (int) DB::selectOne('PRAGMA recursive_triggers')->recursive_triggers;

        try {
            foreach ([0, 1] as $recursiveTriggers) {
                DB::statement('PRAGMA recursive_triggers = '.($recursiveTriggers === 1 ? 'ON' : 'OFF'));

                foreach ([
                    [
                        'INSERT OR REPLACE INTO conversations (id, public_id, relationship_instance_id, status, opened_at, closed_at, close_reason, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        [$first->id, $first->public_id, $first->relationship_instance_id, 'provisioning', null, null, null, $first->created_at, $first->updated_at],
                    ],
                    [
                        'REPLACE INTO conversations (id, public_id, relationship_instance_id, status, opened_at, closed_at, close_reason, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        [$first->id + 100, $first->public_id, $second->relationship_instance_id, 'provisioning', null, null, null, $second->created_at, $second->updated_at],
                    ],
                    [
                        'INSERT OR REPLACE INTO conversations (id, public_id, relationship_instance_id, status, opened_at, closed_at, close_reason, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                        [$first->id + 200, (string) Str::uuid(), $first->relationship_instance_id, 'provisioning', null, null, null, $first->created_at, $first->updated_at],
                    ],
                ] as [$sql, $bindings]) {
                    try {
                        DB::insert($sql, $bindings);
                        $this->fail('A replacement insert must be rejected before it can delete an existing row.');
                    } catch (QueryException) {
                        $this->assertSame($first->public_id, DB::table('conversations')->where('id', $firstId)->value('public_id'));
                        $this->assertSame($second->public_id, DB::table('conversations')->where('id', $secondId)->value('public_id'));
                        $this->assertDatabaseCount('conversations', 2);
                    }
                }

                try {
                    DB::statement(
                        'UPDATE OR REPLACE conversations SET public_id = ? WHERE id = ?',
                        [$second->public_id, $firstId],
                    );
                    $this->fail('UPDATE OR REPLACE cannot change a conversation identity.');
                } catch (QueryException) {
                    $this->assertSame($first->public_id, DB::table('conversations')->where('id', $firstId)->value('public_id'));
                    $this->assertSame($second->public_id, DB::table('conversations')->where('id', $secondId)->value('public_id'));
                }

                try {
                    DB::statement(
                        "INSERT INTO conversations (id, public_id, relationship_instance_id, status, opened_at, closed_at, close_reason, created_at, updated_at) VALUES (?, ?, ?, 'provisioning', NULL, NULL, NULL, ?, ?) ON CONFLICT(relationship_instance_id) DO UPDATE SET status = 'closed', closed_at = CURRENT_TIMESTAMP, close_reason = 'upsert_rewrite'",
                        [$first->id + 300, (string) Str::uuid(), $first->relationship_instance_id, $first->created_at, $first->updated_at],
                    );
                    $this->fail('ON CONFLICT DO UPDATE cannot replace a conversation or its lifecycle state.');
                } catch (QueryException) {
                    $this->assertSame('provisioning', DB::table('conversations')->where('id', $firstId)->value('status'));
                    $this->assertDatabaseCount('conversations', 2);
                }
            }
        } finally {
            DB::statement('PRAGMA recursive_triggers = '.($originalRecursiveTriggers === 1 ? 'ON' : 'OFF'));
        }

        try {
            DB::table('conversations')->where('id', $firstId)->delete();
            $this->fail('Conversation history cannot be deleted directly.');
        } catch (QueryException) {
            $this->assertDatabaseCount('conversations', 2);
        }
    }

    public function test_incremental_lifecycle_migration_preserves_existing_rows(): void
    {
        [$relationship, $student] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $message = Message::query()->create([
            'conversation_id' => $conversation->id,
            'sender_user_id' => $student->id,
            'body' => 'Preserve across the additive lifecycle migration.',
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $attachment = MessageAttachment::query()->create([
            'message_id' => $message->id,
            'conversation_id' => $conversation->id,
            'owner_user_id' => $student->id,
            'storage_disk' => 'private',
            'storage_key' => 'migration-preserve/'.Str::uuid().'.bin',
            'original_name' => 'preserve.bin',
            'detected_mime_type' => 'application/octet-stream',
            'extension' => 'bin',
            'byte_size' => 32,
            'sha256' => hash('sha256', 'preserved-bytes'),
        ]);

        $before = [
            'conversations' => DB::table('conversations')->where('id', $conversation->id)->get()->map(fn ($row) => (array) $row)->all(),
            'members' => DB::table('conversation_members')->where('conversation_id', $conversation->id)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            'messages' => DB::table('messages')->where('id', $message->id)->get()->map(fn ($row) => (array) $row)->all(),
            'attachments' => DB::table('message_attachments')->where('id', $attachment->id)->get()->map(fn ($row) => (array) $row)->all(),
        ];

        $migration = require database_path('migrations/2026_12_28_000000_install_sqlite_conversation_lifecycle_guards.php');
        $migration->up();

        $after = [
            'conversations' => DB::table('conversations')->where('id', $conversation->id)->get()->map(fn ($row) => (array) $row)->all(),
            'members' => DB::table('conversation_members')->where('conversation_id', $conversation->id)->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            'messages' => DB::table('messages')->where('id', $message->id)->get()->map(fn ($row) => (array) $row)->all(),
            'attachments' => DB::table('message_attachments')->where('id', $attachment->id)->get()->map(fn ($row) => (array) $row)->all(),
        ];

        $this->assertSame($before, $after);
    }

    public function test_incremental_hardening_migration_preserves_existing_messaging_history(): void
    {
        [$relationship, $student] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $message = Message::query()->create([
            'conversation_id' => $conversation->id,
            'sender_user_id' => $student->id,
            'body' => 'Preserve history while adding hardening guards.',
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $historicalAttachmentRow = array_replace(
            $this->attachmentRow($message, $student),
            ['scan_status' => 'clean'],
        );
        $this->withoutSqliteTriggersForFixture(
            ['message_attachments_pending_insert_guard'],
            fn () => DB::table('message_attachments')->insert($historicalAttachmentRow),
        );

        $before = [
            'conversation' => (array) DB::table('conversations')->where('id', $conversation->id)->first(),
            'members' => DB::table('conversation_members')->where('conversation_id', $conversation->id)
                ->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            'message' => (array) DB::table('messages')->where('id', $message->id)->first(),
            'attachment' => (array) DB::table('message_attachments')
                ->where('public_id', $historicalAttachmentRow['public_id'])->first(),
        ];

        $migration = require database_path('migrations/2026_12_30_000000_harden_internal_messaging_guards.php');
        $migration->up();

        $after = [
            'conversation' => (array) DB::table('conversations')->where('id', $conversation->id)->first(),
            'members' => DB::table('conversation_members')->where('conversation_id', $conversation->id)
                ->orderBy('id')->get()->map(fn ($row) => (array) $row)->all(),
            'message' => (array) DB::table('messages')->where('id', $message->id)->first(),
            'attachment' => (array) DB::table('message_attachments')
                ->where('public_id', $historicalAttachmentRow['public_id'])->first(),
        ];

        $this->assertSame($before, $after);
    }

    public function test_relationship_and_conversation_closure_roll_back_together_on_failure(): void
    {
        [$relationship] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $openedAt = $conversation->opened_at;

        DB::unprepared(<<<'SQL'
            CREATE TEMP TRIGGER fail_relationship_lifecycle_update
            BEFORE UPDATE OF ended_at ON relationship_instances
            FOR EACH ROW
            WHEN OLD.ended_at IS NULL AND NEW.ended_at IS NOT NULL
            BEGIN
                SELECT RAISE(ABORT, 'injected relationship lifecycle failure');
            END
        SQL);

        try {
            try {
                app(ConversationLifecycleService::class)->endRelationshipInstance(
                    $relationship,
                    now(),
                    'rollback_test',
                );
                $this->fail('The injected relationship update failure should abort the lifecycle transaction.');
            } catch (QueryException) {
                $this->assertNull($relationship->fresh()->ended_at);
                $this->assertSame(Conversation::STATUS_OPEN, $conversation->fresh()->status);
                $this->assertEquals($openedAt, $conversation->fresh()->opened_at);
            }
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS fail_relationship_lifecycle_update');
        }
    }

    public function test_incremental_lifecycle_migration_fails_before_ddl_on_inconsistent_data(): void
    {
        [$relationship] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        DB::unprepared('DROP TRIGGER conversations_check_constraints_update');
        DB::unprepared('DROP TRIGGER conversations_lifecycle_authorization');
        DB::table('conversations')->where('id', $conversation->id)->update(['opened_at' => null]);

        $triggersBefore = collect(DB::select("SELECT name FROM sqlite_master WHERE type = 'trigger'"))
            ->pluck('name')->sort()->values()->all();

        try {
            $migration = require database_path('migrations/2026_12_28_000000_install_sqlite_conversation_lifecycle_guards.php');
            $migration->up();
            $this->fail('The additive migration must reject inconsistent existing conversation state.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('has an invalid state', $exception->getMessage());
        }

        $this->assertSame(Conversation::STATUS_OPEN, DB::table('conversations')->where('id', $conversation->id)->value('status'));
        $this->assertNull(DB::table('conversations')->where('id', $conversation->id)->value('opened_at'));
        $triggersAfter = collect(DB::select("SELECT name FROM sqlite_master WHERE type = 'trigger'"))
            ->pluck('name')->sort()->values()->all();
        $this->assertSame($triggersBefore, $triggersAfter);
    }

    public function test_valid_relationship_creates_exactly_two_members_in_one_open_conversation(): void
    {
        [$relationship, $student, $supervisor] = $this->studentSupervisorRelationship();

        $conversation = Conversation::createForRelationship($relationship);

        $this->assertSame(Conversation::STATUS_OPEN, $conversation->status);
        $this->assertNotNull($conversation->opened_at);
        $this->assertSame(
            DB::table('conversations')->where('id', $conversation->id)->value('opened_at'),
            $conversation->getRawOriginal('opened_at'),
        );
        $this->assertSame($relationship->id, $conversation->relationship_instance_id);
        $this->assertDatabaseCount('conversation_members', 2);
        $this->assertSame(
            [$student->id, $supervisor->id],
            $conversation->members()->orderBy('slot')->pluck('user_id')->all(),
        );
        $this->assertSame([1, 2], $conversation->members()->orderBy('slot')->pluck('slot')->all());
    }

    public function test_slot_check_and_unique_constraints_prevent_a_third_or_duplicate_member(): void
    {
        [$relationship, $student] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $outsider = $this->createUser(['admin']);

        try {
            DB::table('conversation_members')->insert([
                'conversation_id' => $conversation->id,
                'slot' => 3,
                'user_id' => $outsider->id,
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('A third slot must violate the SQLite CHECK constraint.');
        } catch (QueryException) {
            $this->assertDatabaseCount('conversation_members', 2);
        }

        try {
            DB::table('conversation_members')->insert([
                'conversation_id' => $conversation->id,
                'slot' => 1,
                'user_id' => $student->id,
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('A duplicate member slot must violate a unique constraint.');
        } catch (QueryException) {
            $this->assertDatabaseCount('conversation_members', 2);
        }
    }

    public function test_member_must_match_the_relationship_participant_assigned_to_its_slot(): void
    {
        [$relationship] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $outsider = $this->createUser(['admin']);

        try {
            DB::table('conversation_members')->insert([
                'conversation_id' => $conversation->id,
                'slot' => 2,
                'user_id' => $outsider->id,
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
            $this->fail('A nonparticipant cannot be inserted into a relationship slot.');
        } catch (QueryException) {
            $this->assertDatabaseCount('conversation_members', 2);
        }
    }

    public function test_liaison_student_relationship_type_is_rejected_by_direct_sql(): void
    {
        $group = $this->createGroup();
        $student = $this->createUser(['student'], $group);
        $liaison = $this->createUser(['industry_liaison'], $group);
        $proposal = $this->createProposal($student, null, $group);

        try {
            DB::table('relationship_instances')->insert(
                $this->rawRelationshipRow('industry_liaison_student', $student, $liaison, $proposal, $group),
            );
            $this->fail('SQLite must reject a forbidden relationship type at insertion.');
        } catch (QueryException) {
            $this->assertDatabaseCount('relationship_instances', 0);
            $this->assertDatabaseCount('conversations', 0);
        }
    }

    public function test_sqlite_rejects_invalid_relationship_type_on_direct_insert_and_update(): void
    {
        $group = $this->createGroup();
        $student = $this->createUser(['student'], $group);
        $supervisor = $this->createUser(['supervisor'], $group);
        $proposal = $this->createProposal($student, $supervisor, $group);

        try {
            DB::table('relationship_instances')->insert(
                $this->rawRelationshipRow('not_a_relationship_type', $student, $supervisor, $proposal, $group),
            );
            $this->fail('SQLite must reject an unlisted type on direct insertion.');
        } catch (QueryException) {
            $this->assertDatabaseCount('relationship_instances', 0);
        }

        $relationship = app(RelationshipLifecycleService::class)
            ->reconcileProposal($proposal)
            ->firstWhere('relationship_type', 'student_supervisor');
        $this->assertNotNull($relationship);

        try {
            DB::table('relationship_instances')
                ->where('id', $relationship->id)
                ->update(['relationship_type' => 'not_a_relationship_type']);
            $this->fail('SQLite must reject an unlisted type on direct update.');
        } catch (QueryException) {
            $this->assertDatabaseHas('relationship_instances', [
                'id' => $relationship->id,
                'relationship_type' => 'student_supervisor',
            ]);
        }

        try {
            DB::table('relationship_instances')
                ->where('id', $relationship->id)
                ->update(['relationship_type' => 'industry_liaison_supervisor']);
            $this->fail('A listed type with roles incompatible with the participants must be rejected on update.');
        } catch (QueryException) {
            $this->assertDatabaseHas('relationship_instances', [
                'id' => $relationship->id,
                'relationship_type' => 'student_supervisor',
            ]);
        }
    }

    public function test_sqlite_rejects_allowed_relationship_types_with_incompatible_participant_roles(): void
    {
        $group = $this->createGroup();
        $student = $this->createUser(['student'], $group);
        $liaison = $this->createUser(['industry_liaison'], $group);
        $proposal = $this->createProposal($student, null, $group);

        try {
            DB::table('relationship_instances')->insert(
                $this->rawRelationshipRow('student_supervisor', $student, $liaison, $proposal, $group),
            );
            $this->fail('An allowed type must still match both participant role sets.');
        } catch (QueryException) {
            $this->assertDatabaseCount('relationship_instances', 0);
        }
    }

    public function test_sqlite_rejects_changing_participants_after_a_conversation_exists(): void
    {
        [$relationship] = $this->studentSupervisorRelationship();
        Conversation::createForRelationship($relationship);
        $replacementStudent = $this->createUser(['student']);
        $replacementSupervisor = $this->createUser(['supervisor']);

        try {
            DB::table('relationship_instances')
                ->where('id', $relationship->id)
                ->update([
                    'participant_low_id' => $replacementStudent->id,
                    'participant_high_id' => $replacementSupervisor->id,
                ]);
            $this->fail('Participants of a relationship linked to a conversation must be immutable.');
        } catch (QueryException) {
            $this->assertDatabaseHas('relationship_instances', [
                'id' => $relationship->id,
                'participant_low_id' => $relationship->participant_low_id,
                'participant_high_id' => $relationship->participant_high_id,
            ]);
        }
    }

    public function test_open_trigger_rechecks_both_slots_against_the_relationship_participants(): void
    {
        [$relationship, $student] = $this->studentSupervisorRelationshipWithoutConversation();
        $outsider = $this->createUser(['admin']);
        $now = now();
        // Seed a legacy/provisioning row with deliberately invalid members so this test can
        // exercise the open-transition guard independently of the new lifecycle insert guards.
        $conversationId = $this->withoutSqliteTriggersForFixture([
            'conversations_lifecycle_insert_authorization',
            'conversation_members_lifecycle_insert_authorization',
            'conversation_members_validate_insert',
        ], function () use ($relationship, $student, $outsider, $now): int {
            $conversationId = DB::table('conversations')->insertGetId([
                'public_id' => (string) Str::uuid(),
                'relationship_instance_id' => $relationship->id,
                'status' => Conversation::STATUS_PROVISIONING,
                'opened_at' => null,
                'closed_at' => null,
                'close_reason' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            DB::table('conversation_members')->insert([
                [
                    'conversation_id' => $conversationId,
                    'slot' => 1,
                    'user_id' => $student->id,
                    'joined_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'conversation_id' => $conversationId,
                    'slot' => 2,
                    'user_id' => $outsider->id,
                    'joined_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);

            return (int) $conversationId;
        });

        try {
            app(ConversationLifecycleService::class)->openProvisionedConversation($conversationId);
            $this->fail('A mismatched member slot must prevent the conversation from opening.');
        } catch (QueryException) {
            $this->assertDatabaseHas('conversations', [
                'id' => $conversationId,
                'status' => Conversation::STATUS_PROVISIONING,
            ]);
        }

        try {
            DB::table('conversations')->where('id', $conversationId)->update([
                'status' => Conversation::STATUS_OPEN,
                'opened_at' => DB::raw('CURRENT_TIMESTAMP'),
            ]);
            $this->fail('A failed service call must not leave the SQLite authorization scope active.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('authorized application service', $exception->getMessage());
        }
    }

    public function test_open_provisioned_conversation_rechecks_the_current_resolved_relationship(): void
    {
        [$relationship, $student, $supervisor] = $this->studentSupervisorRelationshipWithoutConversation();
        $conversationId = $this->insertProvisioningConversation($relationship, [$student, $supervisor]);

        $opened = app(ConversationLifecycleService::class)->openProvisionedConversation($conversationId);

        $this->assertSame(Conversation::STATUS_OPEN, $opened->status);
        $this->assertNotNull($opened->opened_at);
        $this->assertDatabaseCount('conversation_members', 2);
    }

    public function test_open_provisioned_conversation_rejects_a_stale_resolver_relationship(): void
    {
        [$relationship, $student, $supervisor] = $this->studentSupervisorRelationshipWithoutConversation();
        $conversationId = $this->insertProvisioningConversation($relationship, [$student, $supervisor]);
        DB::table('proposals')->where('id', $relationship->proposal_id)->update(['supervisor_id' => null]);

        try {
            app(ConversationLifecycleService::class)->openProvisionedConversation($conversationId);
            $this->fail('A provisioning conversation cannot open after its relationship stops resolving.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('no longer valid', $exception->getMessage());
            $this->assertDatabaseHas('conversations', [
                'id' => $conversationId,
                'status' => Conversation::STATUS_PROVISIONING,
                'opened_at' => null,
            ]);
        }
    }

    public function test_authenticated_conversation_api_requires_membership_and_exposes_only_public_fields(): void
    {
        [$relationship, $student, $supervisor] = $this->studentSupervisorRelationship();
        $conversation = $relationship->conversation()->firstOrFail();
        $admin = $this->createUser(['admin']);
        $outsider = $this->createUser(['student']);

        Sanctum::actingAs($student);
        $this->getJson('/api/conversations')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $conversation->public_id)
            ->assertJsonPath('data.0.status', Conversation::STATUS_OPEN)
            ->assertJsonMissingPath('data.0.relationship_instance_id')
            ->assertJsonMissingPath('data.0.members');
        $detail = $this->getJson('/api/conversations/'.$conversation->public_id)
            ->assertOk()
            ->assertJsonPath('data.id', $conversation->public_id);
        $this->assertSame(['id', 'status', 'opened_at', 'closed_at'], array_keys($detail->json('data')));

        Sanctum::actingAs($supervisor);
        $this->getJson('/api/conversations/'.$conversation->public_id)->assertOk();

        foreach ([$outsider, $admin] as $nonMember) {
            Sanctum::actingAs($nonMember);
            $this->getJson('/api/conversations')->assertOk()->assertJsonCount(0, 'data');
            $this->getJson('/api/conversations/'.$conversation->public_id)->assertNotFound();
        }
    }

    public function test_reconciliation_repairs_a_legacy_open_episode_without_a_conversation(): void
    {
        [$proposal] = $this->unreconciledStudentSupervisorProposal();
        $resolved = app(RelationshipResolver::class)->resolveForProposal($proposal);
        $attributes = $resolved[array_key_first($resolved)];
        $attributes['episode_number'] = 1;
        $attributes['started_at'] = now();
        $attributes['ended_at'] = null;
        $attributes['end_reason'] = null;
        $legacyEpisode = RelationshipInstance::query()->create($attributes);
        $this->assertDatabaseCount('conversations', 0);

        app(RelationshipLifecycleService::class)->reconcileProposal($proposal);
        app(RelationshipLifecycleService::class)->reconcileProposal($proposal);

        $conversation = $legacyEpisode->fresh()->conversation;
        $this->assertNotNull($conversation);
        $this->assertSame(Conversation::STATUS_OPEN, $conversation->status);
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('conversation_members', 2);
    }

    public function test_relationship_instance_has_one_conversation_and_reconciliation_is_idempotent(): void
    {
        [$relationship] = $this->studentSupervisorRelationship();
        $first = Conversation::createForRelationship($relationship);
        $second = Conversation::createForRelationship($relationship->fresh());

        $this->assertSame($first->id, $second->id);
        $this->assertContains(
            ['relationship_instance_id'],
            $this->sqliteUniqueIndexColumns('conversations'),
            'The database must retain its unique relationship-instance constraint.',
        );
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('conversation_members', 2);
    }

    public function test_membership_of_an_open_conversation_cannot_be_changed_or_removed(): void
    {
        [$relationship] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $member = $conversation->members()->firstOrFail();

        try {
            DB::table('conversation_members')->where('id', $member->id)->update(['slot' => 2]);
            $this->fail('Open conversation membership must be immutable.');
        } catch (QueryException) {
            $this->assertDatabaseCount('conversation_members', 2);
        }

        try {
            DB::table('conversation_members')->where('id', $member->id)->delete();
            $this->fail('Open conversation members cannot be removed.');
        } catch (QueryException) {
            $this->assertDatabaseCount('conversation_members', 2);
        }
    }

    public function test_conversation_cannot_be_inserted_directly_outside_lifecycle_authorization(): void
    {
        [$relationship] = $this->studentSupervisorRelationship();
        $now = now();

        try {
            DB::table('conversations')->insert([
                'public_id' => (string) Str::uuid(),
                'relationship_instance_id' => $relationship->id,
                'status' => Conversation::STATUS_PROVISIONING,
                'opened_at' => null,
                'closed_at' => null,
                'close_reason' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->fail('Only ConversationLifecycleService may create a conversation.');
        } catch (QueryException) {
            $this->assertDatabaseCount('conversations', 1);
            $this->assertDatabaseCount('conversation_members', 2);
        }

        try {
            Conversation::query()->create([
                'relationship_instance_id' => $relationship->id,
                'status' => Conversation::STATUS_PROVISIONING,
            ]);
            $this->fail('Eloquent cannot create a conversation outside the lifecycle service.');
        } catch (QueryException) {
            $this->assertDatabaseCount('conversations', 1);
            $this->assertDatabaseCount('conversation_members', 2);
        }
    }

    public function test_direct_member_insert_cannot_change_an_open_conversation_membership(): void
    {
        [$relationship] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $outsider = $this->createUser(['admin']);
        $now = now();

        try {
            DB::table('conversation_members')->insert([
                'conversation_id' => $conversation->id,
                'slot' => 1,
                'user_id' => $outsider->id,
                'joined_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->fail('A direct SQL insert cannot add a member outside lifecycle provisioning.');
        } catch (QueryException) {
            $this->assertDatabaseCount('conversation_members', 2);
            $this->assertSame(Conversation::STATUS_OPEN, $conversation->fresh()->status);
        }

        try {
            ConversationMember::query()->create([
                'conversation_id' => $conversation->id,
                'slot' => 1,
                'user_id' => $outsider->id,
                'joined_at' => $now,
            ]);
            $this->fail('Eloquent cannot add a member outside lifecycle provisioning.');
        } catch (QueryException) {
            $this->assertDatabaseCount('conversation_members', 2);
            $this->assertSame(Conversation::STATUS_OPEN, $conversation->fresh()->status);
        }
    }

    public function test_direct_member_insert_into_provisioning_requires_lifecycle_authorization(): void
    {
        [$relationship, $student] = $this->studentSupervisorRelationshipWithoutConversation();
        $conversationId = $this->insertProvisioningConversation($relationship);
        $now = now();

        foreach ([
            fn () => DB::table('conversation_members')->insert([
                'conversation_id' => $conversationId,
                'slot' => 1,
                'user_id' => $student->id,
                'joined_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]),
            fn () => ConversationMember::query()->create([
                'conversation_id' => $conversationId,
                'slot' => 1,
                'user_id' => $student->id,
                'joined_at' => $now,
            ]),
        ] as $insert) {
            try {
                $insert();
                $this->fail('Conversation members can only be inserted within lifecycle provisioning.');
            } catch (QueryException) {
                $this->assertDatabaseCount('conversation_members', 0);
            }
        }
    }

    public function test_messages_require_an_authorized_conversation_member(): void
    {
        [$relationship] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $outsider = $this->createUser(['admin']);

        try {
            DB::table('messages')->insert($this->messageRow($conversation, $outsider));
            $this->fail('A nonmember cannot write a message to the conversation.');
        } catch (QueryException) {
            $this->assertDatabaseCount('messages', 0);
        }
    }

    public function test_messages_reject_replace_for_every_unique_key_and_upsert_for_supported_keys_with_recursive_triggers_off_and_on(): void
    {
        [$relationship, $sender] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $existing = Message::query()->create([
            'conversation_id' => $conversation->id,
            'sender_user_id' => $sender->id,
            'body' => 'Original message history.',
            'idempotency_key' => 'original-key-'.Str::uuid(),
        ]);
        $original = (array) DB::table('messages')->where('id', $existing->id)->first();
        $originalRecursiveTriggers = (int) DB::selectOne('PRAGMA recursive_triggers')->recursive_triggers;
        $messageIdColumn = collect(DB::select("PRAGMA table_info('messages')"))->firstWhere('name', 'id');
        $messageUniqueIndexes = $this->sqliteUniqueIndexColumns('messages');
        $this->assertSame(1, (int) $messageIdColumn->pk);
        $this->assertContains(['public_id'], $messageUniqueIndexes);
        $this->assertContains(
            ['conversation_id', 'sender_user_id', 'idempotency_key'],
            $messageUniqueIndexes,
        );
        $this->assertContains(['id', 'conversation_id', 'sender_user_id'], $messageUniqueIndexes);

        $conflicts = [
            ['primary id', ['id' => $existing->id], ['id']],
            ['public_id', ['public_id' => $existing->public_id], ['public_id']],
            [
                'conversation/sender/idempotency key',
                ['idempotency_key' => $existing->idempotency_key],
                ['conversation_id', 'sender_user_id', 'idempotency_key'],
            ],
            [
                'id/conversation/sender attachment-owner composite unique key',
                [
                    'id' => $existing->id,
                    'conversation_id' => $existing->conversation_id,
                    'sender_user_id' => $existing->sender_user_id,
                ],
                // SQLite lists this UNIQUE index with these exact columns, but its ON CONFLICT
                // matcher rejects indexes containing id because id is INTEGER PRIMARY KEY/rowid.
                // Keep this case for OR REPLACE; do not count it as UPSERT coverage.
                null,
            ],
        ];

        // The Conversation and member are created through the valid lifecycle fixture, and every
        // candidate reuses their valid IDs. The guard's explicit RAISE message distinguishes its
        // rejection from FK or other SQL constraint failures. The composite owner key includes the
        // primary id, so that duplicate necessarily also conflicts with the primary key and cannot
        // be isolated here without changing the schema.
        try {
            foreach ([0, 1] as $recursiveTriggers) {
                DB::statement('PRAGMA recursive_triggers = '.($recursiveTriggers === 1 ? 'ON' : 'OFF'));

                foreach ($conflicts as [$constraint, $overrides, $conflictColumns]) {
                    $candidate = array_replace(
                        $this->messageRow($conversation, $sender),
                        $overrides,
                        ['body' => 'Attempted replacement.'],
                    );
                    $columns = array_keys($candidate);
                    $quotedColumns = implode(', ', array_map(fn (string $column): string => "`{$column}`", $columns));
                    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
                    $bindings = array_values($candidate);

                    foreach (['OR REPLACE', 'UPSERT'] as $writeMode) {
                        // The SQLite-only composite UNIQUE key containing the INTEGER PRIMARY KEY
                        // above has no usable ON CONFLICT target; it is intentionally OR REPLACE-only.
                        if ($writeMode === 'UPSERT' && $conflictColumns === null) {
                            continue;
                        }

                        if ($writeMode === 'OR REPLACE') {
                            $sql = "INSERT OR REPLACE INTO messages ({$quotedColumns}) VALUES ({$placeholders})";
                        } else {
                            $target = implode(', ', array_map(
                                fn (string $column): string => "`{$column}`",
                                $conflictColumns,
                            ));
                            $sql = "INSERT INTO messages ({$quotedColumns}) VALUES ({$placeholders}) "
                                ."ON CONFLICT ({$target}) DO UPDATE SET body = excluded.body";
                        }

                        try {
                            DB::statement($sql, $bindings);
                            $this->fail("{$writeMode} must not replace messages conflicting on {$constraint}.");
                        } catch (QueryException $exception) {
                            $this->assertStringContainsString('messages conflict writes are forbidden', $exception->getMessage());
                            $this->assertSame(
                                $original,
                                (array) DB::table('messages')->where('id', $existing->id)->first(),
                                "A conflict on {$constraint} must leave the original message unchanged.",
                            );
                            $this->assertDatabaseCount('messages', 1);
                        }
                    }
                }
            }
        } finally {
            DB::statement('PRAGMA recursive_triggers = '.($originalRecursiveTriggers === 1 ? 'ON' : 'OFF'));
        }
    }

    public function test_message_idempotency_unique_key_is_scoped_to_conversation_and_sender(): void
    {
        $group = $this->createGroup();
        $student = $this->createUser(['student'], $group);
        $supervisor = $this->createUser(['supervisor'], $group);
        $firstProposal = $this->createProposal($student, $supervisor, $group);
        $secondProposal = $this->createProposal($student, $supervisor, $group);
        $relationships = app(RelationshipLifecycleService::class)
            ->reconcileProposals([$firstProposal->id, $secondProposal->id])
            ->where('relationship_type', 'student_supervisor')
            ->values();
        $this->assertCount(2, $relationships);
        $firstConversation = Conversation::createForRelationship($relationships[0]);
        $secondConversation = Conversation::createForRelationship($relationships[1]);
        $key = 'scope-key-'.Str::uuid();

        Message::query()->create([
            'conversation_id' => $firstConversation->id,
            'sender_user_id' => $student->id,
            'body' => 'First message for this idempotency key.',
            'idempotency_key' => $key,
        ]);

        try {
            DB::table('messages')->insert(array_replace(
                $this->messageRow($firstConversation, $student),
                ['idempotency_key' => $key],
            ));
            $this->fail('A non-null key must be unique within one conversation and sender pair.');
        } catch (QueryException) {
            $this->assertDatabaseCount('messages', 1);
        }

        DB::table('messages')->insert(array_replace(
            $this->messageRow($firstConversation, $supervisor),
            ['idempotency_key' => $key],
        ));
        DB::table('messages')->insert(array_replace(
            $this->messageRow($secondConversation, $student),
            ['idempotency_key' => $key],
        ));

        $this->assertDatabaseCount('messages', 3);
    }

    public function test_message_body_accepts_exactly_20000_unicode_codepoints_and_rejects_20001(): void
    {
        [$relationship, $sender] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);

        DB::table('messages')->insert(array_replace(
            $this->messageRow($conversation, $sender),
            ['body' => str_repeat('é', 20000)],
        ));
        $this->assertDatabaseCount('messages', 1);

        try {
            DB::table('messages')->insert(array_replace(
                $this->messageRow($conversation, $sender),
                ['body' => str_repeat('é', 20001)],
            ));
            $this->fail('A message body over 20000 Unicode codepoints must be rejected.');
        } catch (QueryException) {
            $this->assertDatabaseCount('messages', 1);
        }
    }

    public function test_attachment_must_reference_its_valid_message_and_the_message_sender(): void
    {
        [$relationship, $student, $supervisor] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $message = Message::query()->create([
            'conversation_id' => $conversation->id,
            'sender_user_id' => $student->id,
            'body' => 'A message with a private attachment.',
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $wrongOwner = $supervisor;

        try {
            DB::table('message_attachments')->insert($this->attachmentRow($message, $wrongOwner));
            $this->fail('An attachment cannot be attributed to a different member than the message sender.');
        } catch (QueryException) {
            $this->assertDatabaseCount('message_attachments', 0);
        }

        try {
            DB::table('message_attachments')->insert($this->attachmentRow($message, $student, $message->id + 999));
            $this->fail('An attachment cannot reference a nonexistent message.');
        } catch (QueryException) {
            $this->assertDatabaseCount('message_attachments', 0);
        }
    }

    public function test_message_attachments_must_start_pending_and_reject_direct_clean_or_rejected_inserts(): void
    {
        [$relationship, $student] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $message = Message::query()->create([
            'conversation_id' => $conversation->id,
            'sender_user_id' => $student->id,
            'body' => 'Attachment scan state coverage.',
            'idempotency_key' => (string) Str::uuid(),
        ]);

        DB::table('message_attachments')->insert($this->attachmentRow($message, $student));
        $this->assertSame('pending', DB::table('message_attachments')->value('scan_status'));

        foreach (['clean', 'rejected'] as $initialStatus) {
            try {
                DB::table('message_attachments')->insert(array_replace(
                    $this->attachmentRow($message, $student),
                    ['scan_status' => $initialStatus],
                ));
                $this->fail("A new attachment cannot claim {$initialStatus} before trusted scanning.");
            } catch (QueryException) {
                $this->assertDatabaseCount('message_attachments', 1);
            }
        }
    }

    public function test_direct_updates_cannot_finalize_or_reclassify_attachment_scan_status(): void
    {
        [$relationship, $student] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $message = Message::query()->create([
            'conversation_id' => $conversation->id,
            'sender_user_id' => $student->id,
            'body' => 'Trusted scanner authorization coverage.',
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $attachment = MessageAttachment::query()->create([
            'message_id' => $message->id,
            'conversation_id' => $conversation->id,
            'owner_user_id' => $student->id,
            'storage_disk' => 'private',
            'storage_key' => 'scan-authorization/'.Str::uuid().'.bin',
            'original_name' => 'scan.bin',
            'detected_mime_type' => 'application/octet-stream',
            'extension' => 'bin',
            'byte_size' => 10,
        ]);

        foreach (['clean', 'rejected'] as $attemptedStatus) {
            try {
                DB::table('message_attachments')->where('id', $attachment->id)->update([
                    'scan_status' => $attemptedStatus,
                    'updated_at' => now(),
                ]);
                $this->fail("Direct SQL cannot set scan_status to {$attemptedStatus}.");
            } catch (QueryException) {
                $this->assertSame(
                    'pending',
                    DB::table('message_attachments')->where('id', $attachment->id)->value('scan_status'),
                );
            }
        }
    }

    public function test_trusted_scanner_applies_clean_or_rejected_once_and_mass_assignment_cannot_set_status(): void
    {
        [$relationship, $student] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $message = Message::query()->create([
            'conversation_id' => $conversation->id,
            'sender_user_id' => $student->id,
            'body' => 'Trusted scan result service coverage.',
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $scanService = app(MessageAttachmentScanService::class);
        $cleanAttachment = MessageAttachment::query()->create(array_replace(
            $this->attachmentRow($message, $student),
            ['scan_status' => 'clean'],
        ));
        $this->assertSame('pending', $cleanAttachment->fresh()->scan_status);

        $clean = $scanService->applyResult($cleanAttachment, MessageAttachmentScanResult::CLEAN);
        $this->assertSame('clean', $clean->scan_status);

        try {
            $scanService->applyResult($clean, MessageAttachmentScanResult::REJECTED);
            $this->fail('A final scan result cannot be applied a second time.');
        } catch (LogicException $exception) {
            $this->assertStringContainsString('only be applied once', $exception->getMessage());
        }

        try {
            DB::table('message_attachments')->where('id', $clean->id)->update(['scan_status' => 'rejected']);
            $this->fail('Direct SQL cannot reclassify a final scan result.');
        } catch (QueryException) {
            $this->assertSame('clean', DB::table('message_attachments')->where('id', $clean->id)->value('scan_status'));
        }

        $rejectedAttachment = MessageAttachment::query()->create($this->attachmentRow($message, $student));
        $rejected = $scanService->applyResult($rejectedAttachment, MessageAttachmentScanResult::REJECTED);
        $this->assertSame('rejected', $rejected->scan_status);

        $pendingAfterFailure = MessageAttachment::query()->create($this->attachmentRow($message, $student));
        DB::unprepared(<<<'SQL'
            CREATE TEMP TRIGGER fail_attachment_scan_update
            BEFORE UPDATE OF scan_status ON message_attachments
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'injected scan service failure');
            END
        SQL);
        try {
            try {
                $scanService->applyResult($pendingAfterFailure, MessageAttachmentScanResult::CLEAN);
                $this->fail('The injected scan failure must abort the result transaction.');
            } catch (QueryException) {
                $this->assertSame(
                    'pending',
                    DB::table('message_attachments')->where('id', $pendingAfterFailure->id)->value('scan_status'),
                );
            }
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS fail_attachment_scan_update');
        }

        try {
            DB::table('message_attachments')->where('id', $pendingAfterFailure->id)->update([
                'scan_status' => 'clean',
            ]);
            $this->fail('A failed scan operation must not leave scanner authorization active.');
        } catch (QueryException) {
            $this->assertSame(
                'pending',
                DB::table('message_attachments')->where('id', $pendingAfterFailure->id)->value('scan_status'),
            );
        }
    }

    public function test_message_attachment_metadata_limits_use_unicode_codepoints_and_reject_nul(): void
    {
        [$relationship, $student] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $message = Message::query()->create([
            'conversation_id' => $conversation->id,
            'sender_user_id' => $student->id,
            'body' => 'Attachment metadata length coverage.',
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $limits = [
            'storage_disk' => 40,
            'storage_key' => 512,
            'original_name' => 255,
            'detected_mime_type' => 127,
            'extension' => 16,
        ];

        $expectedRows = 0;
        foreach ($limits as $field => $maximum) {
            $atLimit = str_repeat('é', $maximum);
            DB::table('message_attachments')->insert(array_replace(
                $this->attachmentRow($message, $student),
                [$field => $atLimit],
            ));
            $expectedRows++;
            $this->assertDatabaseCount('message_attachments', $expectedRows);

            try {
                DB::table('message_attachments')->insert(array_replace(
                    $this->attachmentRow($message, $student),
                    [$field => str_repeat('é', $maximum + 1)],
                ));
                $this->fail("{$field} must reject {$maximum}+1 Unicode codepoints.");
            } catch (QueryException) {
                $this->assertDatabaseCount('message_attachments', $expectedRows);
            }
        }

        foreach ($limits as $field => $maximum) {
            $nulPosition = intdiv($maximum, 2);
            $nulValue = str_repeat('x', $nulPosition)
                ."\0"
                .str_repeat('y', $maximum - $nulPosition - 1);
            $this->assertSame($maximum, strlen($nulValue));

            try {
                DB::table('message_attachments')->insert(array_replace(
                    $this->attachmentRow($message, $student),
                    [$field => $nulValue],
                ));
                $this->fail("{$field} must reject an embedded NUL character within its length limit.");
            } catch (QueryException) {
                $this->assertDatabaseCount('message_attachments', count($limits));
            }
        }
    }

    public function test_message_attachments_reject_replace_and_upsert_for_every_unique_key_with_recursive_triggers_off_and_on(): void
    {
        [$relationship, $student] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $message = Message::query()->create([
            'conversation_id' => $conversation->id,
            'sender_user_id' => $student->id,
            'body' => 'Attachment conflict guard coverage.',
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $existing = MessageAttachment::query()->create([
            'message_id' => $message->id,
            'conversation_id' => $conversation->id,
            'owner_user_id' => $student->id,
            'storage_disk' => 'private',
            'storage_key' => 'replace-guard/'.Str::uuid().'.bin',
            'original_name' => 'original.bin',
            'detected_mime_type' => 'application/octet-stream',
            'extension' => 'bin',
            'byte_size' => 18,
        ]);
        $original = (array) DB::table('message_attachments')->where('id', $existing->id)->first();
        $originalRecursiveTriggers = (int) DB::selectOne('PRAGMA recursive_triggers')->recursive_triggers;
        $attachmentIdColumn = collect(DB::select("PRAGMA table_info('message_attachments')"))->firstWhere('name', 'id');
        $attachmentUniqueIndexes = $this->sqliteUniqueIndexColumns('message_attachments');
        $this->assertSame(1, (int) $attachmentIdColumn->pk);
        $this->assertContains(['public_id'], $attachmentUniqueIndexes);
        $this->assertContains(['storage_disk', 'storage_key'], $attachmentUniqueIndexes);
        $conflicts = [
            ['primary id', ['id' => $existing->id], ['id']],
            ['public_id', ['public_id' => $existing->public_id], ['public_id']],
            [
                'storage disk/key',
                [
                    'storage_disk' => $existing->storage_disk,
                    'storage_key' => $existing->storage_key,
                ],
                ['storage_disk', 'storage_key'],
            ],
        ];

        // The message, Conversation, and owner come from valid persisted fixtures; candidate rows
        // retain those valid foreign-key values and vary only the selected unique-key collision.
        // The guard's explicit RAISE message distinguishes its rejection from FK or other SQL
        // constraint failures; state/count checks below still verify history was not rewritten.
        try {
            foreach ([0, 1] as $recursiveTriggers) {
                DB::statement('PRAGMA recursive_triggers = '.($recursiveTriggers === 1 ? 'ON' : 'OFF'));

                foreach ($conflicts as [$constraint, $overrides, $conflictColumns]) {
                    $candidate = array_replace(
                        $this->attachmentRow($message, $student),
                        $overrides,
                        ['original_name' => 'Attempted replacement.bin'],
                    );
                    $columns = array_keys($candidate);
                    $quotedColumns = implode(', ', array_map(fn (string $column): string => "`{$column}`", $columns));
                    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
                    $bindings = array_values($candidate);

                    foreach (['OR REPLACE', 'UPSERT'] as $writeMode) {
                        if ($writeMode === 'OR REPLACE') {
                            $sql = "INSERT OR REPLACE INTO message_attachments ({$quotedColumns}) VALUES ({$placeholders})";
                        } else {
                            $target = implode(', ', array_map(
                                fn (string $column): string => "`{$column}`",
                                $conflictColumns,
                            ));
                            $sql = "INSERT INTO message_attachments ({$quotedColumns}) VALUES ({$placeholders}) "
                                ."ON CONFLICT ({$target}) DO UPDATE SET original_name = excluded.original_name";
                        }

                        try {
                            DB::statement($sql, $bindings);
                            $this->fail("{$writeMode} must not replace message attachments conflicting on {$constraint}.");
                        } catch (QueryException $exception) {
                            $this->assertStringContainsString(
                                'message attachments conflict writes are forbidden',
                                $exception->getMessage(),
                            );
                            $this->assertSame(
                                $original,
                                (array) DB::table('message_attachments')->where('id', $existing->id)->first(),
                                "A conflict on {$constraint} must leave the original attachment unchanged.",
                            );
                            $this->assertDatabaseCount('message_attachments', 1);
                        }
                    }
                }
            }
        } finally {
            DB::statement('PRAGMA recursive_triggers = '.($originalRecursiveTriggers === 1 ? 'ON' : 'OFF'));
        }
    }

    public function test_normal_message_and_attachment_inserts_work_with_recursive_triggers_off_and_on(): void
    {
        [$relationship, $student] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $originalRecursiveTriggers = (int) DB::selectOne('PRAGMA recursive_triggers')->recursive_triggers;

        try {
            foreach ([0, 1] as $recursiveTriggers) {
                DB::statement('PRAGMA recursive_triggers = '.($recursiveTriggers === 1 ? 'ON' : 'OFF'));

                $messageRow = $this->messageRow($conversation, $student);
                DB::table('messages')->insert($messageRow);
                $message = Message::query()->where('public_id', $messageRow['public_id'])->firstOrFail();
                DB::table('message_attachments')->insert($this->attachmentRow($message, $student));

                $expectedCount = $recursiveTriggers + 1;
                $this->assertDatabaseCount('messages', $expectedCount);
                $this->assertDatabaseCount('message_attachments', $expectedCount);
            }
        } finally {
            DB::statement('PRAGMA recursive_triggers = '.($originalRecursiveTriggers === 1 ? 'ON' : 'OFF'));
        }
    }

    public function test_closing_the_relationship_closes_writes_but_preserves_conversation_history(): void
    {
        [$relationship, $student] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $message = Message::query()->create([
            'conversation_id' => $conversation->id,
            'sender_user_id' => $student->id,
            'body' => 'Historical message retained after relationship closure.',
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $attachment = MessageAttachment::query()->create([
            'message_id' => $message->id,
            'conversation_id' => $conversation->id,
            'owner_user_id' => $student->id,
            'storage_disk' => 'private',
            'storage_key' => 'message-attachments/'.Str::uuid().'.pdf',
            'original_name' => 'report.pdf',
            'detected_mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'byte_size' => 128,
            'sha256' => hash('sha256', 'private-test-file'),
        ]);

        $openedAt = $conversation->opened_at;
        app(ConversationLifecycleService::class)->endRelationshipInstance(
            $relationship,
            now(),
            'test_relationship_closed',
        );

        $this->assertSame(Conversation::STATUS_CLOSED, $conversation->fresh()->status);
        $this->assertNotNull($conversation->fresh()->closed_at);
        $this->assertEquals($openedAt, $conversation->fresh()->opened_at);
        $this->assertDatabaseHas('messages', ['id' => $message->id, 'body' => $message->body]);
        $this->assertDatabaseHas('message_attachments', [
            'id' => $attachment->id,
            'message_id' => $message->id,
            'storage_key' => $attachment->storage_key,
        ]);

        try {
            DB::table('conversations')->where('id', $conversation->id)->update([
                'status' => Conversation::STATUS_OPEN,
                'closed_at' => null,
                'close_reason' => null,
            ]);
            $this->fail('A closed conversation cannot be reopened.');
        } catch (QueryException) {
            $this->assertSame(Conversation::STATUS_CLOSED, $conversation->fresh()->status);
        }

        try {
            Message::query()->create([
                'conversation_id' => $conversation->id,
                'sender_user_id' => $student->id,
                'body' => 'This must not be accepted after closure.',
                'idempotency_key' => (string) Str::uuid(),
            ]);
            $this->fail('A closed relationship must block new messages.');
        } catch (QueryException) {
            $this->assertDatabaseCount('messages', 1);
            $this->assertDatabaseCount('message_attachments', 1);
        }
    }

    public function test_ending_relationship_closes_provisioning_conversation_without_fake_open_time(): void
    {
        [$relationship] = $this->studentSupervisorRelationshipWithoutConversation();
        $now = now();
        $conversationId = $this->insertProvisioningConversation($relationship);

        app(ConversationLifecycleService::class)->endRelationshipInstance(
            $relationship,
            $now,
            'provisioning_relationship_ended',
        );

        $conversation = DB::table('conversations')->where('id', $conversationId)->first();
        $this->assertSame(Conversation::STATUS_CLOSED, $conversation->status);
        $this->assertNull($conversation->opened_at);
        $this->assertNotNull($conversation->closed_at);
        $this->assertSame('provisioning_relationship_ended', $conversation->close_reason);

        try {
            DB::table('conversations')->where('id', $conversationId)->update([
                'status' => Conversation::STATUS_OPEN,
                'opened_at' => now(),
                'closed_at' => null,
                'close_reason' => null,
            ]);
            $this->fail('A conversation closed from provisioning cannot be reopened.');
        } catch (QueryException) {
            $this->assertSame(
                Conversation::STATUS_CLOSED,
                DB::table('conversations')->where('id', $conversationId)->value('status'),
            );
        }
    }

    public function test_generic_identity_trigger_error_without_a_winning_episode_is_not_swallowed(): void
    {
        [$relationship] = $this->studentSupervisorRelationshipWithoutConversation();
        DB::unprepared(<<<'SQL'
            CREATE TEMP TRIGGER reject_conversation_identity_test
            BEFORE INSERT ON conversations
            FOR EACH ROW
            BEGIN
                SELECT RAISE(ABORT, 'conversation identity/history cannot be replaced');
            END
        SQL);

        try {
            try {
                Conversation::createForRelationship($relationship);
                $this->fail('A trigger identity error without an existing episode conversation must propagate.');
            } catch (QueryException $exception) {
                $this->assertStringContainsString(
                    'conversation identity/history cannot be replaced',
                    $exception->getMessage(),
                );
                $this->assertDatabaseCount('conversations', 0);
                $this->assertDatabaseCount('conversation_members', 0);
            }
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS reject_conversation_identity_test');
        }
    }

    public function test_failed_conversation_creation_rolls_back_relationship_episode_and_members(): void
    {
        [$proposal] = $this->unreconciledStudentSupervisorProposal();
        DB::unprepared(<<<'SQL'
            CREATE TEMP TRIGGER fail_second_conversation_member
            BEFORE INSERT ON conversation_members
            FOR EACH ROW
            WHEN NEW.slot = 2
            BEGIN
                SELECT RAISE(ABORT, 'injected failure for atomicity test');
            END
        SQL);

        try {
            try {
                app(RelationshipLifecycleService::class)->reconcileProposal($proposal);
                $this->fail('The injected second-member failure should abort relationship and conversation creation.');
            } catch (QueryException) {
                $this->assertDatabaseCount('relationship_instances', 0);
                $this->assertDatabaseCount('conversations', 0);
                $this->assertDatabaseCount('conversation_members', 0);
            }
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS fail_second_conversation_member');
        }
    }

    public function test_failed_open_rolls_back_relationship_episode_conversation_and_members(): void
    {
        [$proposal] = $this->unreconciledStudentSupervisorProposal();
        DB::unprepared(<<<'SQL'
            CREATE TEMP TRIGGER fail_conversation_open
            BEFORE UPDATE OF status ON conversations
            FOR EACH ROW
            WHEN OLD.status = 'provisioning' AND NEW.status = 'open'
            BEGIN
                SELECT RAISE(ABORT, 'injected open failure');
            END
        SQL);

        try {
            try {
                app(RelationshipLifecycleService::class)->reconcileProposal($proposal);
                $this->fail('The injected open failure must roll back all lifecycle changes.');
            } catch (QueryException) {
                $this->assertDatabaseCount('relationship_instances', 0);
                $this->assertDatabaseCount('conversations', 0);
                $this->assertDatabaseCount('conversation_members', 0);
            }
        } finally {
            DB::unprepared('DROP TRIGGER IF EXISTS fail_conversation_open');
        }
    }

    public function test_models_expose_the_expected_relationships(): void
    {
        [$relationship] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $member = $conversation->members()->firstOrFail();
        $message = Message::query()->create([
            'conversation_id' => $conversation->id,
            'sender_user_id' => $member->user_id,
            'body' => 'Relationship model coverage.',
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $attachment = MessageAttachment::query()->create([
            'message_id' => $message->id,
            'conversation_id' => $conversation->id,
            'owner_user_id' => $member->user_id,
            'storage_disk' => 'private',
            'storage_key' => 'message-attachments/'.Str::uuid().'.txt',
            'original_name' => 'note.txt',
            'detected_mime_type' => 'text/plain',
            'extension' => 'txt',
            'byte_size' => 5,
        ]);

        $this->assertInstanceOf(RelationshipInstance::class, $conversation->relationshipInstance);
        $this->assertCount(2, $conversation->members);
        $this->assertInstanceOf(Conversation::class, $member->conversation);
        $this->assertInstanceOf(User::class, $member->user);
        $this->assertInstanceOf(Conversation::class, $message->conversation);
        $this->assertInstanceOf(User::class, $message->sender);
        $this->assertInstanceOf(Message::class, $attachment->message);
        $this->assertInstanceOf(User::class, $attachment->owner);
        $this->assertInstanceOf(Conversation::class, $relationship->fresh()->conversation);
        $this->assertTrue($member->user->conversations()->whereKey($conversation->id)->exists());
        $this->assertTrue($member->user->sentMessages()->whereKey($message->id)->exists());
    }

    public function test_role_removal_reconciled_by_service_closes_only_incompatible_relationship_and_preserves_history(): void
    {
        [$relationship, $student] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $message = Message::query()->create([
            'conversation_id' => $conversation->id,
            'sender_user_id' => $student->id,
            'body' => 'Retained after a direct role change.',
            'idempotency_key' => (string) Str::uuid(),
        ]);
        $attachment = MessageAttachment::query()->create([
            'message_id' => $message->id,
            'conversation_id' => $conversation->id,
            'owner_user_id' => $student->id,
            'storage_disk' => 'private',
            'storage_key' => 'message-attachments/'.Str::uuid().'.pdf',
            'original_name' => 'role-change.pdf',
            'detected_mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'byte_size' => 128,
            'sha256' => hash('sha256', 'role-change-attachment'),
        ]);

        [$unrelatedRelationship] = $this->studentSupervisorRelationship();
        $unrelatedConversation = Conversation::createForRelationship($unrelatedRelationship);

        // roles is authoritative when nonempty, so removing student from this
        // array invalidates the episode even though legacy role remains student.
        DB::table('users')->where('id', $student->id)->update([
            'role' => 'admin',
            'roles' => json_encode(['admin'], JSON_THROW_ON_ERROR),
        ]);
        app(RelationshipLifecycleService::class)->reconcileForUser($student);

        $endedRelationship = $relationship->fresh();
        $closedConversation = $conversation->fresh();
        $this->assertNotNull($endedRelationship->ended_at);
        $this->assertSame('role_removed', $endedRelationship->end_reason);
        $this->assertSame(Conversation::STATUS_CLOSED, $closedConversation->status);
        $this->assertSame('role_removed', $closedConversation->close_reason);
        $this->assertSame(Conversation::STATUS_OPEN, $unrelatedConversation->fresh()->status);
        $this->assertNull($unrelatedRelationship->fresh()->ended_at);

        // Reintroducing the old role cannot revive an ended episode or conversation.
        DB::table('users')->where('id', $student->id)
            ->update(['roles' => json_encode(['student'], JSON_THROW_ON_ERROR)]);
        $this->assertNotNull($relationship->fresh()->ended_at);
        $this->assertSame(Conversation::STATUS_CLOSED, $conversation->fresh()->status);

        try {
            DB::table('relationship_instances')->where('id', $relationship->id)->update([
                'ended_at' => null,
                'end_reason' => null,
            ]);
            $this->fail('A terminal relationship instance cannot be reopened by resetting ended_at.');
        } catch (QueryException) {
            $this->assertNotNull($relationship->fresh()->ended_at);
            $this->assertSame(Conversation::STATUS_CLOSED, $conversation->fresh()->status);
        }

        try {
            Message::query()->create([
                'conversation_id' => $conversation->id,
                'sender_user_id' => $student->id,
                'body' => 'A closed role-invalidated conversation must reject writes.',
                'idempotency_key' => (string) Str::uuid(),
            ]);
            $this->fail('Role removal must prevent new messages in the closed conversation.');
        } catch (QueryException) {
            $this->assertDatabaseCount('messages', 1);
        }

        $this->assertDatabaseHas('messages', [
            'id' => $message->id,
            'body' => 'Retained after a direct role change.',
        ]);
        $this->assertDatabaseHas('message_attachments', [
            'id' => $attachment->id,
            'message_id' => $message->id,
            'conversation_id' => $conversation->id,
            'owner_user_id' => $student->id,
            'storage_disk' => 'private',
            'storage_key' => $attachment->storage_key,
            'original_name' => 'role-change.pdf',
            'detected_mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'byte_size' => 128,
            'sha256' => $attachment->sha256,
        ]);
    }

    public function test_shared_user_role_change_closes_only_the_relationship_that_loses_compatibility(): void
    {
        $group = $this->createGroup();
        $shared = $this->createUser(['student', 'supervisor'], $group);
        $otherSupervisor = $this->createUser(['supervisor'], $group);
        $firstProposal = $this->createProposal($shared, $otherSupervisor, $group);
        $firstRelationship = app(RelationshipLifecycleService::class)
            ->reconcileProposal($firstProposal)
            ->firstWhere('relationship_type', 'student_supervisor');
        $this->assertNotNull($firstRelationship);

        $otherStudent = $this->createUser(['student'], $group);
        $secondProposal = $this->createProposal($otherStudent, $shared, $group);
        $secondRelationship = app(RelationshipLifecycleService::class)
            ->reconcileProposal($secondProposal)
            ->firstWhere('relationship_type', 'student_supervisor');
        $this->assertNotNull($secondRelationship);

        $firstConversation = Conversation::createForRelationship($firstRelationship);
        $secondConversation = Conversation::createForRelationship($secondRelationship);

        DB::table('users')->where('id', $shared->id)
            ->update(['roles' => json_encode(['supervisor'], JSON_THROW_ON_ERROR)]);
        app(RelationshipLifecycleService::class)->reconcileForUser($shared);

        $this->assertNotNull($firstRelationship->fresh()->ended_at);
        $this->assertSame(Conversation::STATUS_CLOSED, $firstConversation->fresh()->status);
        $this->assertNull($secondRelationship->fresh()->ended_at);
        $this->assertSame(Conversation::STATUS_OPEN, $secondConversation->fresh()->status);
    }

    public function test_staged_role_swap_is_reconciled_by_service_and_closes_history(): void
    {
        [$relationship, $student, $supervisor] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);
        $bridgeRoles = json_encode(['student', 'supervisor'], JSON_THROW_ON_ERROR);

        DB::transaction(function () use ($student, $supervisor, $bridgeRoles): void {
            // Stage the union of old and intended roles for both rows in one
            // multi-row statement, then finalize each row while its counterpart
            // still carries the bridge roles.
            DB::table('users')->whereIn('id', [$student->id, $supervisor->id])
                ->update(['roles' => $bridgeRoles]);

            DB::table('users')->where('id', $student->id)->update([
                'role' => 'supervisor',
                'roles' => json_encode(['supervisor'], JSON_THROW_ON_ERROR),
            ]);
            DB::table('users')->where('id', $supervisor->id)->update([
                'role' => 'student',
                'roles' => json_encode(['student'], JSON_THROW_ON_ERROR),
            ]);
        });

        app(RelationshipLifecycleService::class)->reconcileForUser($student);

        $this->assertSame(['supervisor'], $student->fresh()->roleNames());
        $this->assertSame(['student'], $supervisor->fresh()->roleNames());
        $this->assertNotNull($relationship->fresh()->ended_at);
        $this->assertSame(Conversation::STATUS_CLOSED, $conversation->fresh()->status);
    }

    public function test_role_swap_does_not_make_a_proposal_assignment_valid_in_the_resolver(): void
    {
        [$relationship, $student, $supervisor] = $this->studentSupervisorRelationship();
        $proposal = Proposal::query()->findOrFail($relationship->proposal_id);
        $resolver = app(RelationshipResolver::class);
        $this->assertNotEmpty($resolver->resolveForProposal($proposal));

        DB::table('users')->whereIn('id', [$student->id, $supervisor->id])->update([
            'role' => DB::raw("CASE WHEN id = {$student->id} THEN 'supervisor' ELSE 'student' END"),
            'roles' => DB::raw(
                "CASE WHEN id = {$student->id} THEN '[\"supervisor\"]' ELSE '[\"student\"]' END",
            ),
        ]);

        $this->assertSame([], $resolver->resolveForProposal($proposal->fresh()));
    }

    public function test_legacy_role_update_does_not_invalidate_nonempty_canonical_roles(): void
    {
        [$relationship, $student] = $this->studentSupervisorRelationship();
        $conversation = Conversation::createForRelationship($relationship);

        DB::table('users')->where('id', $student->id)->update(['role' => 'admin']);
        app(RelationshipLifecycleService::class)->reconcileForUser($student);

        $this->assertNull($relationship->fresh()->ended_at);
        $this->assertSame(Conversation::STATUS_OPEN, $conversation->fresh()->status);
    }

    public function test_null_and_empty_roles_fall_back_to_the_legacy_role(): void
    {
        [$nullRolesRelationship, $nullRolesStudent] = $this->studentSupervisorRelationship();
        $nullRolesConversation = Conversation::createForRelationship($nullRolesRelationship);
        DB::table('users')->where('id', $nullRolesStudent->id)->update(['roles' => null]);
        app(RelationshipLifecycleService::class)->reconcileForUser($nullRolesStudent);
        $this->assertNull($nullRolesRelationship->fresh()->ended_at);
        $this->assertSame(Conversation::STATUS_OPEN, $nullRolesConversation->fresh()->status);

        [$emptyRolesRelationship, $emptyRolesStudent] = $this->studentSupervisorRelationship();
        $emptyRolesConversation = Conversation::createForRelationship($emptyRolesRelationship);
        DB::table('users')->where('id', $emptyRolesStudent->id)
            ->update(['roles' => json_encode([], JSON_THROW_ON_ERROR)]);
        app(RelationshipLifecycleService::class)->reconcileForUser($emptyRolesStudent);
        $this->assertNull($emptyRolesRelationship->fresh()->ended_at);
        $this->assertSame(Conversation::STATUS_OPEN, $emptyRolesConversation->fresh()->status);
    }

    public function test_roles_must_be_null_or_a_valid_json_array(): void
    {
        $user = $this->createUser(['student']);

        foreach ([
            '{"student":true}',
            '"student"',
            '7',
            'true',
            'not-json',
        ] as $invalidRoles) {
            $invalidInsertEmail = 'invalid-roles-'.Str::uuid().'@example.test';
            try {
                DB::table('users')->insert([
                    'name' => 'Invalid roles insert',
                    'email' => $invalidInsertEmail,
                    'password' => Hash::make('test-only-password'),
                    'role' => 'student',
                    'roles' => $invalidRoles,
                    'is_active' => true,
                    'is_anonymized' => false,
                    'academic_group' => null,
                    'academic_group_id' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $this->fail("SQLite must reject invalid/non-array roles on INSERT: {$invalidRoles}");
            } catch (QueryException) {
                $this->assertDatabaseMissing('users', ['email' => $invalidInsertEmail]);
            }

            try {
                DB::table('users')->where('id', $user->id)->update(['roles' => $invalidRoles]);
                $this->fail("SQLite must reject invalid/non-array roles value: {$invalidRoles}");
            } catch (QueryException) {
                $this->assertSame(
                    json_encode(['student'], JSON_THROW_ON_ERROR),
                    DB::table('users')->where('id', $user->id)->value('roles'),
                );
            }
        }

        DB::table('users')->where('id', $user->id)->update(['roles' => null]);
        $this->assertNull(DB::table('users')->where('id', $user->id)->value('roles'));
        DB::table('users')->where('id', $user->id)
            ->update(['roles' => json_encode([], JSON_THROW_ON_ERROR)]);
        $this->assertSame('[]', DB::table('users')->where('id', $user->id)->value('roles'));
    }

    private function assertDirectConversationInsertIsRejected(RelationshipInstance $relationship): void
    {
        $now = now();
        try {
            DB::table('conversations')->insert([
                'public_id' => (string) Str::uuid(),
                'relationship_instance_id' => $relationship->id,
                'status' => Conversation::STATUS_PROVISIONING,
                'opened_at' => null,
                'closed_at' => null,
                'close_reason' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
            $this->fail('A failed lifecycle operation must not leave authorization active.');
        } catch (QueryException) {
            $this->assertDatabaseCount('conversations', 0);
            $this->assertDatabaseCount('conversation_members', 0);
        }
    }

    private function insertProvisioningConversation(
        RelationshipInstance $relationship,
        ?array $members = null,
    ): int {
        // Legacy-state fixture only: production writes cannot persist provisioning rows outside
        // the lifecycle transaction. Temporarily remove only the authorization gates for setup.
        return $this->withoutSqliteTriggersForFixture([
            'conversations_lifecycle_insert_authorization',
            'conversation_members_lifecycle_insert_authorization',
        ], function () use ($relationship, $members): int {
            $now = now();
            $conversationId = DB::table('conversations')->insertGetId([
                'public_id' => (string) Str::uuid(),
                'relationship_instance_id' => $relationship->id,
                'status' => Conversation::STATUS_PROVISIONING,
                'opened_at' => null,
                'closed_at' => null,
                'close_reason' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            foreach ($members ?? [] as $slot => $member) {
                DB::table('conversation_members')->insert([
                    'conversation_id' => $conversationId,
                    'slot' => $slot + 1,
                    'user_id' => $member->id,
                    'joined_at' => $now,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }

            return (int) $conversationId;
        });
    }

    private function sqliteUniqueIndexColumns(string $table): array
    {
        $uniqueIndexes = [];
        foreach (DB::select("PRAGMA index_list('{$table}')") as $index) {
            if ((int) $index->unique !== 1) {
                continue;
            }

            $indexName = str_replace('"', '""', (string) $index->name);
            $columns = DB::select('PRAGMA index_info("'.$indexName.'")');
            $uniqueIndexes[] = array_map(
                static fn (object $column): string => (string) $column->name,
                $columns,
            );
        }

        return $uniqueIndexes;
    }

    private function withoutSqliteTriggersForFixture(array $triggerNames, callable $operation): mixed
    {
        $definitions = [];
        foreach ($triggerNames as $triggerName) {
            $trigger = DB::selectOne(
                "SELECT sql FROM sqlite_master WHERE type = 'trigger' AND name = ?",
                [$triggerName],
            );
            if ($trigger !== null) {
                $definitions[$triggerName] = $trigger->sql;
            }
        }

        try {
            foreach (array_keys($definitions) as $triggerName) {
                DB::unprepared('DROP TRIGGER "'.str_replace('"', '""', $triggerName).'"');
            }

            return $operation();
        } finally {
            $restorationFailure = null;
            foreach ($definitions as $triggerName => $definition) {
                try {
                    DB::unprepared('DROP TRIGGER IF EXISTS "'.str_replace('"', '""', $triggerName).'"');
                } catch (\Throwable $exception) {
                    $restorationFailure ??= $exception;
                }

                try {
                    DB::unprepared($definition);
                } catch (\Throwable $exception) {
                    $restorationFailure ??= $exception;
                }
            }

            if ($restorationFailure !== null) {
                throw $restorationFailure;
            }
        }
    }

    private function studentSupervisorRelationshipWithoutConversation(): array
    {
        [$proposal, $student, $supervisor] = $this->unreconciledStudentSupervisorProposal();
        $resolved = app(RelationshipResolver::class)->resolveForProposal($proposal);
        $attributes = $resolved[array_key_first($resolved)];
        $attributes['episode_number'] = 1;
        $attributes['started_at'] = now();
        $attributes['ended_at'] = null;
        $attributes['end_reason'] = null;
        $relationship = RelationshipInstance::query()->create($attributes);

        return [$relationship, $student, $supervisor];
    }

    private function unreconciledStudentSupervisorProposal(): array
    {
        $group = $this->createGroup();
        $student = $this->createUser(['student'], $group);
        $supervisor = $this->createUser(['supervisor'], $group);
        $proposal = $this->createProposal($student, $supervisor, $group);

        return [$proposal, $student, $supervisor];
    }

    private function studentSupervisorRelationship(): array
    {
        $group = $this->createGroup();
        $student = $this->createUser(['student'], $group);
        $supervisor = $this->createUser(['supervisor'], $group);
        $proposal = $this->createProposal($student, $supervisor, $group);
        $relationship = app(RelationshipLifecycleService::class)
            ->reconcileProposal($proposal)
            ->firstWhere('relationship_type', 'student_supervisor');

        $this->assertNotNull($relationship, 'The fixture must resolve a valid student/supervisor relationship.');

        return [$relationship, $student, $supervisor];
    }

    private function createGroup(): AcademicGroup
    {
        return AcademicGroup::query()->create([
            'name' => 'Messaging schema group '.Str::uuid(),
            'is_active' => true,
        ]);
    }

    private function createUser(array $roles, ?AcademicGroup $group = null): User
    {
        return User::query()->create([
            'name' => 'Messaging test user',
            'email' => 'messaging-'.Str::uuid().'@example.test',
            'password' => Hash::make('test-only-password'),
            'role' => $roles[0],
            'roles' => $roles,
            'academic_group' => $group?->name,
            'academic_group_id' => $group?->id,
            'is_active' => true,
        ]);
    }

    private function createProposal(User $student, ?User $supervisor, AcademicGroup $group): Proposal
    {
        return Proposal::query()->create([
            'student_id' => $student->id,
            'supervisor_id' => $supervisor?->id,
            'academic_group_id' => $group->id,
            'title' => 'Messaging schema fixture',
            'project_description' => 'Fixture only.',
            'methodology' => 'Fixture method.',
            'status' => 'draft',
        ]);
    }

    private function rawRelationshipRow(
        string $type,
        User $first,
        User $second,
        Proposal $proposal,
        AcademicGroup $group,
    ): array {
        $participantIds = [(int) $first->id, (int) $second->id];
        sort($participantIds);
        $now = now();

        return [
            'public_id' => (string) Str::uuid(),
            'relationship_type' => $type,
            'participant_low_id' => $participantIds[0],
            'participant_high_id' => $participantIds[1],
            'proposal_id' => $proposal->id,
            'academic_group_id' => $group->id,
            'referral_event_id' => null,
            'source_key' => hash('sha256', $type.'|'.$proposal->id.'|'.Str::uuid()),
            'episode_number' => 1,
            'started_at' => $now,
            'ended_at' => null,
            'end_reason' => null,
            'source_snapshot' => json_encode(['proposal_id' => $proposal->id]),
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    private function messageRow(Conversation $conversation, User $sender): array
    {
        $now = now();

        return [
            'public_id' => (string) Str::uuid(),
            'conversation_id' => $conversation->id,
            'sender_user_id' => $sender->id,
            'body' => 'Test message.',
            'idempotency_key' => (string) Str::uuid(),
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    private function attachmentRow(Message $message, User $owner, ?int $messageId = null): array
    {
        $now = now();

        return [
            'public_id' => (string) Str::uuid(),
            'message_id' => $messageId ?? $message->id,
            'conversation_id' => $message->conversation_id,
            'owner_user_id' => $owner->id,
            'storage_disk' => 'private',
            'storage_key' => 'message-attachments/'.Str::uuid().'.bin',
            'original_name' => 'file.bin',
            'detected_mime_type' => 'application/octet-stream',
            'extension' => 'bin',
            'byte_size' => 16,
            'sha256' => hash('sha256', 'test-attachment'),
            'scan_status' => 'pending',
            'created_at' => $now,
            'updated_at' => $now,
        ];
    }

    private function forceIsolatedSqliteEnvironment(): void
    {
        foreach ([
            'DB_CONNECTION' => 'sqlite',
            'DB_DATABASE' => ':memory:',
            'DB_URL' => '',
        ] as $key => $value) {
            $this->originalDatabaseEnvironment[$key] = [
                'process' => getenv($key),
                'env_exists' => array_key_exists($key, $_ENV),
                'env' => $_ENV[$key] ?? null,
                'server_exists' => array_key_exists($key, $_SERVER),
                'server' => $_SERVER[$key] ?? null,
            ];
            putenv($key.'='.$value);
            $_ENV[$key] = $value;
            $_SERVER[$key] = $value;
        }
    }

    private function restoreDatabaseEnvironment(): void
    {
        foreach ($this->originalDatabaseEnvironment as $key => $original) {
            if ($original['process'] === false) {
                putenv($key);
            } else {
                putenv($key.'='.$original['process']);
            }

            if ($original['env_exists']) {
                $_ENV[$key] = $original['env'];
            } else {
                unset($_ENV[$key]);
            }

            if ($original['server_exists']) {
                $_SERVER[$key] = $original['server'];
            } else {
                unset($_SERVER[$key]);
            }
        }
    }
}

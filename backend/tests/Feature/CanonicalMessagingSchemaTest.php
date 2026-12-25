<?php

namespace Tests\Feature;

use App\Models\AcademicGroup;
use App\Models\Conversation;
use App\Models\PrivateConversation;
use App\Models\PrivateConversationLegacySource;
use App\Models\PrivateMessage;
use App\Models\Proposal;
use App\Models\RelationshipInstance;
use App\Models\User;
use App\Services\Messaging\RelationshipLifecycleService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class CanonicalMessagingSchemaTest extends TestCase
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
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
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

    public function test_public_id_is_nullable_unique_and_has_no_non_null_guard_in_stage_two(): void
    {
        $this->assertTrue(Schema::hasColumn('users', 'public_id'));
        $column = collect(DB::select("PRAGMA table_info('users')"))->firstWhere('name', 'public_id');
        $this->assertNotNull($column);
        $this->assertSame(0, (int) $column->notnull);
        $this->assertContains(['public_id'], $this->sqliteUniqueIndexColumns('users'));

        $first = User::factory()->create();
        $second = User::factory()->create();
        $this->assertNull($first->fresh()->getAttribute('public_id'));
        $this->assertNull($second->fresh()->getAttribute('public_id'));

        $publicId = (string) Str::uuid();
        DB::table('users')->where('id', $first->id)->update(['public_id' => $publicId]);
        try {
            DB::table('users')->where('id', $second->id)->update(['public_id' => $publicId]);
            $this->fail('The users public_id unique index must reject duplicate non-null values.');
        } catch (QueryException) {
            $this->assertSame($publicId, DB::table('users')->where('id', $first->id)->value('public_id'));
            $this->assertNull(DB::table('users')->where('id', $second->id)->value('public_id'));
        }

        $triggers = collect(DB::select("SELECT name FROM sqlite_master WHERE type = 'trigger'"))
            ->pluck('name')->all();
        $this->assertNotContains('users_public_id_not_null_insert', $triggers);
        $this->assertNotContains('users_public_id_not_null_update', $triggers);
    }

    public function test_canonical_tables_have_expected_columns_indexes_and_restricting_foreign_keys(): void
    {
        foreach ([
            'private_conversations' => [
                'public_id', 'participant_low_id', 'participant_high_id', 'created_at', 'updated_at',
            ],
            'private_conversation_legacy_sources' => [
                'private_conversation_id', 'legacy_conversation_id', 'created_at',
            ],
            'private_messages' => [
                'public_id', 'private_conversation_id', 'sender_user_id', 'body', 'idempotency_key',
                'created_at', 'updated_at',
            ],
        ] as $table => $columns) {
            $this->assertTrue(Schema::hasTable($table));
            $this->assertTrue(Schema::hasColumns($table, $columns));

            foreach (DB::select("PRAGMA foreign_key_list('{$table}')") as $foreignKey) {
                $this->assertSame('RESTRICT', strtoupper($foreignKey->on_delete));
                $this->assertNotSame('CASCADE', strtoupper($foreignKey->on_delete));
            }
        }

        $this->assertContains(
            ['participant_low_id', 'participant_high_id'],
            $this->sqliteUniqueIndexColumns('private_conversations'),
        );
        $this->assertContains(['public_id'], $this->sqliteUniqueIndexColumns('private_conversations'));
        $legacySourceUniqueIndexes = $this->sqliteUniqueIndexColumns('private_conversation_legacy_sources');
        $this->assertContains(['legacy_conversation_id'], $legacySourceUniqueIndexes);
        $this->assertNotContains(
            ['private_conversation_id', 'legacy_conversation_id'],
            $legacySourceUniqueIndexes,
            'The composite unique is redundant because legacy_conversation_id is already unique.',
        );
        $this->assertContains(['public_id'], $this->sqliteUniqueIndexColumns('private_messages'));
        $this->assertContains(
            ['private_conversation_id', 'sender_user_id', 'idempotency_key'],
            $this->sqliteUniqueIndexColumns('private_messages'),
        );

        $privateMessageIndexes = $this->sqliteIndexColumns('private_messages');
        $this->assertContains(
            ['private_conversation_id', 'created_at', 'id'],
            $privateMessageIndexes,
        );

        $conversationSql = DB::table('sqlite_master')->where('type', 'table')
            ->where('name', 'private_conversations')->value('sql');
        $messageSql = DB::table('sqlite_master')->where('type', 'table')
            ->where('name', 'private_messages')->value('sql');
        $this->assertStringContainsString('CHECK (participant_low_id < participant_high_id)', $conversationSql);
        $this->assertStringContainsString('private_messages_body_check', $messageSql);
        $this->assertStringContainsString('private_messages_idempotency_key_check', $messageSql);
    }

    public function test_conversation_pair_constraints_and_sqlite_guards_reject_invalid_and_replacing_writes(): void
    {
        [$first, $second] = $this->twoUsers();
        $third = $this->createUser(['industry_liaison']);
        [$lowId, $highId] = $this->orderedIds($first, $second);
        $conversation = $this->insertPrivateConversation($lowId, $highId);
        [$otherLow, $otherHigh] = $this->orderedIds($first, $third);

        foreach ([
            ['participant_low_id' => $lowId, 'participant_high_id' => $lowId],
            ['participant_low_id' => $highId, 'participant_high_id' => $lowId],
            ['participant_low_id' => $lowId, 'participant_high_id' => $highId],
        ] as $pair) {
            $this->assertQueryRejected(fn () => DB::table('private_conversations')->insert(array_merge([
                'public_id' => (string) Str::uuid(),
                'created_at' => now(),
                'updated_at' => now(),
            ], $pair)));
            $this->assertSame(1, DB::table('private_conversations')->count());
        }

        $duplicatePublicId = [
            'public_id' => $conversation->public_id,
            'participant_low_id' => $otherLow,
            'participant_high_id' => $otherHigh,
            'created_at' => now(),
            'updated_at' => now(),
        ];
        $this->assertQueryRejected(fn () => DB::table('private_conversations')->insert($duplicatePublicId));
        $this->assertSame(1, DB::table('private_conversations')->count());

        $previousRecursiveSetting = (int) DB::selectOne('PRAGMA recursive_triggers')->recursive_triggers;
        try {
            foreach ([0, 1] as $recursiveTriggers) {
                DB::statement('PRAGMA recursive_triggers = '.($recursiveTriggers === 1 ? 'ON' : 'OFF'));
                $this->assertQueryRejected(fn () => DB::statement(
                    'INSERT OR REPLACE INTO private_conversations '
                    .'(id, public_id, participant_low_id, participant_high_id, created_at, updated_at) '
                    .'VALUES (?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)',
                    [$conversation->id, (string) Str::uuid(), $lowId, $highId],
                ));
                $this->assertSame($conversation->public_id, DB::table('private_conversations')->value('public_id'));
            }
        } finally {
            DB::statement('PRAGMA recursive_triggers = '.($previousRecursiveSetting === 1 ? 'ON' : 'OFF'));
        }

        $this->assertQueryRejected(fn () => DB::table('private_conversations')
            ->where('id', $conversation->id)->update(['updated_at' => now()]));
        $this->assertQueryRejected(fn () => DB::table('private_conversations')
            ->where('id', $conversation->id)->delete());
        $this->assertSame(1, DB::table('private_conversations')->count());
    }

    public function test_private_messages_enforce_sender_membership_body_limits_and_immutability(): void
    {
        [$first, $second, $outsider] = $this->threeUsers();
        [$lowId, $highId] = $this->orderedIds($first, $second);
        $conversation = $this->insertPrivateConversation($lowId, $highId);

        try {
            DB::table('private_messages')->insert($this->messageRow($conversation, $outsider, 'valid body'));
            $this->fail('Only one of the canonical thread participants may be the sender.');
        } catch (QueryException) {
            $this->assertSame(0, DB::table('private_messages')->count());
        }

        foreach ([
            str_repeat('x', 20001),
            "nul\0byte",
            '   ',
            "\t\r\n",
            "\u{00A0}",
            "\u{2003}",
            "\u{3000}",
        ] as $invalidBody) {
            try {
                DB::table('private_messages')->insert($this->messageRow($conversation, $first, $invalidBody));
                $this->fail('The private message body CHECK must reject invalid input.');
            } catch (QueryException) {
                $this->assertSame(0, DB::table('private_messages')->count());
            }
        }

        $valid = $this->messageRow($conversation, $first, str_repeat('é', 20000));
        DB::table('private_messages')->insert($valid);
        $this->assertSame(1, DB::table('private_messages')->count());

        $duplicateKey = $valid;
        $duplicateKey['public_id'] = (string) Str::uuid();
        $this->assertQueryRejected(fn () => DB::table('private_messages')->insert($duplicateKey));
        $this->assertSame(1, DB::table('private_messages')->count());

        $duplicatePublicId = $this->messageRow($conversation, $first, 'Different idempotency key.');
        $duplicatePublicId['public_id'] = $valid['public_id'];
        $this->assertQueryRejected(fn () => DB::table('private_messages')->insert($duplicatePublicId));
        $this->assertSame(1, DB::table('private_messages')->count());

        $messageId = DB::table('private_messages')->value('id');
        $previousRecursiveSetting = (int) DB::selectOne('PRAGMA recursive_triggers')->recursive_triggers;
        try {
            foreach ([0, 1] as $recursiveTriggers) {
                DB::statement('PRAGMA recursive_triggers = '.($recursiveTriggers === 1 ? 'ON' : 'OFF'));
                $this->assertQueryRejected(fn () => DB::statement(
                    'INSERT OR REPLACE INTO private_messages '
                    .'(id, public_id, private_conversation_id, sender_user_id, body, idempotency_key, created_at, updated_at) '
                    .'VALUES (?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)',
                    [$messageId, (string) Str::uuid(), $conversation->id, $first->id, 'replacement', (string) Str::uuid()],
                ));
                $this->assertSame(str_repeat('é', 20000), DB::table('private_messages')->where('id', $messageId)->value('body'));
            }
        } finally {
            DB::statement('PRAGMA recursive_triggers = '.($previousRecursiveSetting === 1 ? 'ON' : 'OFF'));
        }

        foreach ([
            fn () => DB::table('private_messages')->where('id', $messageId)->update(['body' => 'edited']),
            fn () => DB::table('private_messages')->where('id', $messageId)->delete(),
        ] as $write) {
            $this->assertQueryRejected($write);
            $this->assertSame(str_repeat('é', 20000), DB::table('private_messages')->where('id', $messageId)->value('body'));
        }
    }

    public function test_unmapped_legacy_source_with_a_different_pair_is_rejected_by_the_pair_trigger(): void
    {
        [, $legacyConversation, $student] = $this->legacyConversationFixture();
        $third = $this->createUser(['industry_liaison']);
        [$wrongLow, $wrongHigh] = $this->orderedIds($student, $third);
        $wrongCanonical = $this->insertPrivateConversation($wrongLow, $wrongHigh);

        try {
            DB::table('private_conversation_legacy_sources')->insert([
                'private_conversation_id' => $wrongCanonical->id,
                'legacy_conversation_id' => $legacyConversation->id,
            ]);
            $this->fail('A mismatched legacy participant pair must be rejected.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString(
                'legacy conversation participants do not match canonical thread',
                strtolower($exception->getMessage()),
            );
            $this->assertSame(0, DB::table('private_conversation_legacy_sources')->count());
        }
    }

    public function test_duplicate_legacy_mapping_is_rejected_independently_of_pair_validation(): void
    {
        [, $legacyConversation, $student, $supervisor] = $this->legacyConversationFixture();
        [$lowId, $highId] = $this->orderedIds($student, $supervisor);
        $canonical = $this->insertPrivateConversation($lowId, $highId);
        $mapping = [
            'private_conversation_id' => $canonical->id,
            'legacy_conversation_id' => $legacyConversation->id,
        ];

        DB::table('private_conversation_legacy_sources')->insert($mapping);
        try {
            DB::table('private_conversation_legacy_sources')->insert($mapping);
            $this->fail('A legacy conversation must be mapped at most once.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('legacy source conflicts cannot replace history', strtolower($exception->getMessage()));
            $this->assertSame(1, DB::table('private_conversation_legacy_sources')->count());
        }
    }

    public function test_legacy_mapping_sql_guards_reject_replace_update_delete_and_unique_conflicts(): void
    {
        [, $legacyConversation, $student, $supervisor] = $this->legacyConversationFixture();
        [$lowId, $highId] = $this->orderedIds($student, $supervisor);
        $canonical = $this->insertPrivateConversation($lowId, $highId);
        $mappingId = DB::table('private_conversation_legacy_sources')->insertGetId([
            'private_conversation_id' => $canonical->id,
            'legacy_conversation_id' => $legacyConversation->id,
        ]);
        $original = (array) DB::table('private_conversation_legacy_sources')->where('id', $mappingId)->first();

        $this->assertQueryRejected(fn () => DB::table('private_conversation_legacy_sources')->insert([
            'private_conversation_id' => $canonical->id,
            'legacy_conversation_id' => $legacyConversation->id,
        ]));

        $previousRecursiveSetting = (int) DB::selectOne('PRAGMA recursive_triggers')->recursive_triggers;
        try {
            foreach ([0, 1] as $recursiveTriggers) {
                DB::statement('PRAGMA recursive_triggers = '.($recursiveTriggers === 1 ? 'ON' : 'OFF'));
                $this->assertQueryRejected(fn () => DB::statement(
                    'INSERT OR REPLACE INTO private_conversation_legacy_sources '
                    .'(id, private_conversation_id, legacy_conversation_id, created_at) '
                    .'VALUES (?, ?, ?, CURRENT_TIMESTAMP)',
                    [$mappingId, $canonical->id, $legacyConversation->id],
                ));
                $this->assertSame($original, (array) DB::table('private_conversation_legacy_sources')
                    ->where('id', $mappingId)->first());
            }
        } finally {
            DB::statement('PRAGMA recursive_triggers = '.($previousRecursiveSetting === 1 ? 'ON' : 'OFF'));
        }

        $this->assertQueryRejected(fn () => DB::table('private_conversation_legacy_sources')
            ->where('id', $mappingId)->update(['created_at' => now()]));
        $this->assertQueryRejected(fn () => DB::table('private_conversation_legacy_sources')
            ->where('id', $mappingId)->delete());
        $this->assertSame($original, (array) DB::table('private_conversation_legacy_sources')
            ->where('id', $mappingId)->first());
    }

    public function test_foreign_keys_reject_missing_parents_with_foreign_key_errors(): void
    {
        $user = $this->createUser(['supervisor']);
        $missingId = 9999999;
        $this->assertLessThan($missingId, (int) $user->id);

        $this->assertForeignKeyRejected(fn () => DB::table('private_conversations')->insert([
            'public_id' => (string) Str::uuid(),
            'participant_low_id' => $user->id,
            'participant_high_id' => $missingId,
            'created_at' => now(),
            'updated_at' => now(),
        ]));

        [, $legacyConversation, $student, $supervisor] = $this->legacyConversationFixture();
        [$lowId, $highId] = $this->orderedIds($student, $supervisor);
        $canonical = $this->insertPrivateConversation($lowId, $highId);
        $this->assertForeignKeyRejected(fn () => DB::table('private_conversation_legacy_sources')->insert([
            'private_conversation_id' => 9999999,
            'legacy_conversation_id' => $legacyConversation->id,
        ]));
        $this->assertForeignKeyRejected(fn () => DB::table('private_conversation_legacy_sources')->insert([
            'private_conversation_id' => $canonical->id,
            'legacy_conversation_id' => 9999999,
        ]));

        $this->assertForeignKeyRejected(fn () => DB::table('private_messages')->insert([
            'public_id' => (string) Str::uuid(),
            'private_conversation_id' => 9999999,
            'sender_user_id' => $student->id,
            'body' => 'Valid message body.',
            'idempotency_key' => (string) Str::uuid(),
        ]));
        $this->assertForeignKeyRejected(fn () => DB::table('private_messages')->insert([
            'public_id' => (string) Str::uuid(),
            'private_conversation_id' => $canonical->id,
            'sender_user_id' => 9999999,
            'body' => 'Valid message body.',
            'idempotency_key' => (string) Str::uuid(),
        ]));
    }

    public function test_restrict_foreign_keys_block_deleting_parents_with_canonical_children(): void
    {
        [$first, $second] = $this->twoUsers();
        [$lowId, $highId] = $this->orderedIds($first, $second);
        $conversation = $this->insertPrivateConversation($lowId, $highId);

        $this->assertForeignKeyRejected(fn () => DB::table('users')->where('id', $first->id)->delete());
        $this->assertSame(1, DB::table('private_conversations')->count());

        [, $legacyConversation, $student, $supervisor] = $this->legacyConversationFixture();
        [$legacyLow, $legacyHigh] = $this->orderedIds($student, $supervisor);
        $legacyCanonical = $this->insertPrivateConversation($legacyLow, $legacyHigh);
        DB::table('private_conversation_legacy_sources')->insert([
            'private_conversation_id' => $legacyCanonical->id,
            'legacy_conversation_id' => $legacyConversation->id,
        ]);
        $this->assertDeleteBlockedByForeignKey(
            'private_conversations_no_delete',
            fn () => DB::table('private_conversations')->where('id', $legacyCanonical->id)->delete(),
        );
        $this->assertSame(1, DB::table('private_conversation_legacy_sources')
            ->where('private_conversation_id', $legacyCanonical->id)->count());

        DB::table('private_messages')->insert($this->messageRow($conversation, $first, 'FK restrict fixture'));
        $this->assertDeleteBlockedByForeignKey(
            'private_conversations_no_delete',
            fn () => DB::table('private_conversations')->where('id', $conversation->id)->delete(),
        );
        $this->assertSame(1, DB::table('private_messages')
            ->where('private_conversation_id', $conversation->id)->count());
    }

    public function test_pair_mismatch_rolls_back_a_new_canonical_thread_and_mapping_atomically(): void
    {
        [, $legacyConversation, $student] = $this->legacyConversationFixture();
        $third = $this->createUser(['industry_liaison']);
        [$wrongLow, $wrongHigh] = $this->orderedIds($student, $third);
        $baselineConversations = DB::table('private_conversations')->count();
        $this->assertSame(0, DB::table('private_conversation_legacy_sources')->count());

        try {
            DB::transaction(function () use ($wrongLow, $wrongHigh, $legacyConversation): void {
                $canonical = $this->insertPrivateConversation($wrongLow, $wrongHigh);
                DB::table('private_conversation_legacy_sources')->insert([
                    'private_conversation_id' => $canonical->id,
                    'legacy_conversation_id' => $legacyConversation->id,
                ]);
            });
            $this->fail('A failed mapping must abort the complete transaction.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString(
                'legacy conversation participants do not match canonical thread',
                strtolower($exception->getMessage()),
            );
            $this->assertSame($baselineConversations, DB::table('private_conversations')->count());
            $this->assertSame(0, DB::table('private_conversation_legacy_sources')->count());
        }
    }

    public function test_canonical_models_generate_public_ids_and_database_guards_do_not_use_legacy_udfs(): void
    {
        [$first, $second] = $this->twoUsers();
        [$lowId, $highId] = $this->orderedIds($first, $second);

        $conversation = PrivateConversation::query()->create([
            'participant_low_id' => $lowId,
            'participant_high_id' => $highId,
        ]);
        $message = PrivateMessage::query()->create([
            'private_conversation_id' => $conversation->id,
            'sender_user_id' => $first->id,
            'body' => 'Schema fixture only.',
            'idempotency_key' => (string) Str::uuid(),
        ]);

        $this->assertTrue(Str::isUuid($conversation->public_id));
        $this->assertTrue(Str::isUuid($message->public_id));
        $this->assertFalse(Schema::hasTable('conversation_participants'));

        $canonicalTriggerSql = collect(DB::select(
            "SELECT sql FROM sqlite_master WHERE type = 'trigger' AND name LIKE 'private_%'",
        ))->pluck('sql')->implode("\n");
        $this->assertStringNotContainsString('app_conversation_lifecycle_authorized', $canonicalTriggerSql);
        $this->assertStringNotContainsString('app_message_attachment_scan_authorized', $canonicalTriggerSql);

        try {
            $conversation->delete();
            $this->fail('The canonical Eloquent model must reject deletion.');
        } catch (LogicException) {
            $this->assertDatabaseCount('private_conversations', 1);
        }

        try {
            PrivateConversationLegacySource::query()->create([
                'private_conversation_id' => $conversation->id,
                'legacy_conversation_id' => 999999,
            ]);
            $this->fail('A legacy source must reference an existing legacy conversation.');
        } catch (QueryException) {
            $this->assertDatabaseCount('private_conversation_legacy_sources', 0);
        }
    }

    private function assertQueryRejected(callable $write): void
    {
        try {
            $write();
            $this->fail('The SQL write should have been rejected.');
        } catch (QueryException) {
            // The caller verifies the relevant persisted rows are unchanged.
        }
    }

    private function assertForeignKeyRejected(callable $write): void
    {
        try {
            $write();
            $this->fail('The foreign key violation should have been rejected by SQLite.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('foreign key constraint failed', strtolower($exception->getMessage()));
        }
    }

    /** Temporarily remove the history guard so this assertion reaches SQLite's FK RESTRICT check. */
    private function assertDeleteBlockedByForeignKey(string $blockingTrigger, callable $delete): void
    {
        $this->assertContains($blockingTrigger, [
            'private_conversations_no_delete',
        ]);
        $triggerSql = DB::table('sqlite_master')->where('type', 'trigger')
            ->where('name', $blockingTrigger)->value('sql');
        $this->assertNotEmpty($triggerSql);

        DB::unprepared('DROP TRIGGER "'.$blockingTrigger.'"');
        try {
            $this->assertForeignKeyRejected($delete);
        } finally {
            DB::unprepared($triggerSql);
        }
    }

    private function insertPrivateConversation(int $lowId, int $highId): object
    {
        $id = DB::table('private_conversations')->insertGetId([
            'public_id' => (string) Str::uuid(),
            'participant_low_id' => $lowId,
            'participant_high_id' => $highId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return DB::table('private_conversations')->where('id', $id)->first();
    }

    private function messageRow(object $conversation, User $sender, string $body): array
    {
        return [
            'public_id' => (string) Str::uuid(),
            'private_conversation_id' => $conversation->id,
            'sender_user_id' => $sender->id,
            'body' => $body,
            'idempotency_key' => (string) Str::uuid(),
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function twoUsers(): array
    {
        return [$this->createUser(['supervisor']), $this->createUser(['department_head'])];
    }

    private function threeUsers(): array
    {
        return [
            $this->createUser(['supervisor']),
            $this->createUser(['department_head']),
            $this->createUser(['industry_liaison']),
        ];
    }

    private function orderedIds(User $first, User $second): array
    {
        $ids = [(int) $first->id, (int) $second->id];
        sort($ids);

        return $ids;
    }

    private function legacyConversationFixture(): array
    {
        $group = AcademicGroup::query()->create([
            'name' => 'Canonical schema fixture '.Str::uuid(),
            'is_active' => true,
        ]);
        $student = $this->createUser(['student'], $group);
        $supervisor = $this->createUser(['supervisor'], $group);
        $proposal = Proposal::query()->create([
            'student_id' => $student->id,
            'supervisor_id' => $supervisor->id,
            'academic_group_id' => $group->id,
            'title' => 'Canonical schema fixture',
            'project_description' => 'Fixture only.',
            'methodology' => 'Fixture method.',
            'status' => 'draft',
        ]);

        $relationship = app(RelationshipLifecycleService::class)
            ->reconcileProposal($proposal)
            ->firstWhere('relationship_type', 'student_supervisor');
        $this->assertNotNull($relationship);

        $legacyConversation = Conversation::query()
            ->where('relationship_instance_id', $relationship->id)
            ->firstOrFail();

        return [$relationship, $legacyConversation, $student, $supervisor];
    }

    private function createUser(array $roles, ?AcademicGroup $group = null): User
    {
        return User::query()->create([
            'name' => 'Canonical schema fixture user',
            'email' => 'canonical-'.Str::uuid().'@example.test',
            'password' => Hash::make('test-only-password'),
            'role' => $roles[0],
            'roles' => $roles,
            'academic_group' => $group?->name,
            'academic_group_id' => $group?->id,
            'is_active' => true,
        ]);
    }

    private function sqliteUniqueIndexColumns(string $table): array
    {
        $columns = [];
        foreach (DB::select("PRAGMA index_list('{$table}')") as $index) {
            if ((int) $index->unique !== 1) {
                continue;
            }
            $columns[] = collect(DB::select("PRAGMA index_info('{$index->name}')"))
                ->sortBy('seqno')
                ->pluck('name')
                ->values()
                ->all();
        }

        return $columns;
    }

    private function sqliteIndexColumns(string $table): array
    {
        $columns = [];
        foreach (DB::select("PRAGMA index_list('{$table}')") as $index) {
            $columns[] = collect(DB::select("PRAGMA index_info('{$index->name}')"))
                ->sortBy('seqno')
                ->pluck('name')
                ->values()
                ->all();
        }

        return $columns;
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

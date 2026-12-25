<?php

namespace Tests\Feature;

use App\Models\PrivateConversation;
use App\Models\PrivateMessage;
use App\Models\PrivateMessageAttachment;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

class CanonicalPrivateMessageAttachmentSchemaTest extends TestCase
{
    use RefreshDatabase;

    private array $originalDatabaseEnvironment = [];

    protected function setUp(): void
    {
        $this->forceIsolatedSqliteEnvironment();
        parent::setUp();

        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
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

    public function test_attachment_schema_belongs_only_to_canonical_messages_and_uses_restricting_foreign_key(): void
    {
        $this->assertTrue(Schema::hasTable('private_message_attachments'));
        $this->assertTrue(Schema::hasColumns('private_message_attachments', [
            'public_id',
            'private_message_id',
            'storage_disk',
            'storage_key',
            'original_name',
            'detected_mime_type',
            'extension',
            'byte_size',
            'sha256',
            'scan_status',
            'created_at',
            'updated_at',
        ]));
        $this->assertFalse(Schema::hasColumns('private_message_attachments', [
            'message_id', 'conversation_id', 'owner_user_id',
        ]));

        $foreignKeys = DB::select("PRAGMA foreign_key_list('private_message_attachments')");
        $this->assertCount(1, $foreignKeys);
        $this->assertSame('private_messages', $foreignKeys[0]->table);
        $this->assertSame('private_message_id', $foreignKeys[0]->from);
        $this->assertSame('RESTRICT', strtoupper($foreignKeys[0]->on_delete));
        $this->assertContains(['public_id'], $this->sqliteUniqueIndexColumns('private_message_attachments'));
        $this->assertContains(
            ['storage_disk', 'storage_key'],
            $this->sqliteUniqueIndexColumns('private_message_attachments'),
        );
        $this->assertContains(
            ['private_message_id', 'id'],
            $this->sqliteIndexColumns('private_message_attachments'),
        );

        // Installing the canonical attachment table does not replace the Legacy table.
        $this->assertTrue(Schema::hasTable('message_attachments'));
        $this->assertTrue(Schema::hasColumns('message_attachments', [
            'message_id', 'conversation_id', 'owner_user_id', 'storage_disk', 'storage_key',
            'original_name', 'detected_mime_type', 'extension', 'byte_size', 'sha256', 'scan_status',
        ]));
    }

    public function test_valid_attachment_is_uuid_keyed_pending_and_related_to_its_canonical_message(): void
    {
        $message = $this->createPrivateMessage();
        $attachment = PrivateMessageAttachment::query()->create($this->attachmentAttributes($message));

        $this->assertTrue(Str::isUuid($attachment->public_id));
        $this->assertSame('pending', $attachment->scan_status);
        $this->assertSame($message->id, $attachment->privateMessage->id);
        $this->assertTrue($message->attachments()->whereKey($attachment->id)->exists());
        $this->assertSame(123, $attachment->byte_size);
        $this->assertSame(hash('sha256', 'sample-file-bytes'), $attachment->sha256);

        $second = PrivateMessageAttachment::query()->create($this->attachmentAttributes($message));
        $this->assertTrue(Str::isUuid($second->public_id));
        $this->assertNotSame($attachment->public_id, $second->public_id);
    }

    public function test_foreign_key_rejects_an_attachment_for_a_missing_canonical_message(): void
    {
        $row = $this->rawAttachmentRow(999999999);

        try {
            DB::table('private_message_attachments')->insert($row);
            $this->fail('An attachment must reference an existing canonical private message.');
        } catch (QueryException $exception) {
            $this->assertStringContainsString('foreign key constraint failed', strtolower($exception->getMessage()));
            $this->assertDatabaseCount('private_message_attachments', 0);
        }
    }

    public function test_public_id_and_storage_object_are_unique_and_conflicts_do_not_replace_rows(): void
    {
        $message = $this->createPrivateMessage();
        $existing = PrivateMessageAttachment::query()->create($this->attachmentAttributes($message));
        $original = (array) DB::table('private_message_attachments')->where('id', $existing->id)->first();

        $duplicatePublicId = $this->rawAttachmentRow($message->id);
        $duplicatePublicId['public_id'] = $existing->public_id;
        $this->assertQueryRejected(fn () => DB::table('private_message_attachments')->insert($duplicatePublicId));

        $duplicateStorageObject = $this->rawAttachmentRow($message->id);
        $duplicateStorageObject['storage_disk'] = $existing->storage_disk;
        $duplicateStorageObject['storage_key'] = $existing->storage_key;
        $this->assertQueryRejected(fn () => DB::table('private_message_attachments')->insert($duplicateStorageObject));
        $this->assertSame($original, (array) DB::table('private_message_attachments')->where('id', $existing->id)->first());
        $this->assertDatabaseCount('private_message_attachments', 1);

        $originalRecursiveTriggers = (int) DB::selectOne('PRAGMA recursive_triggers')->recursive_triggers;
        try {
            foreach ([0, 1] as $recursiveTriggers) {
                DB::statement('PRAGMA recursive_triggers = '.($recursiveTriggers === 1 ? 'ON' : 'OFF'));
                $this->assertQueryRejected(fn () => DB::statement(
                    'INSERT OR REPLACE INTO private_message_attachments '
                    .'(id, public_id, private_message_id, storage_disk, storage_key, original_name, '
                    .'detected_mime_type, extension, byte_size, sha256, scan_status, created_at, updated_at) '
                    .'VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, CURRENT_TIMESTAMP, CURRENT_TIMESTAMP)',
                    [
                        $existing->id,
                        (string) Str::uuid(),
                        $message->id,
                        'private',
                        'new-object-'.Str::uuid().'.pdf',
                        'replacement.pdf',
                        'application/pdf',
                        'pdf',
                        123,
                        hash('sha256', 'replacement'),
                        'pending',
                    ],
                ));
                $this->assertSame($original, (array) DB::table('private_message_attachments')->where('id', $existing->id)->first());
            }
        } finally {
            DB::statement('PRAGMA recursive_triggers = '.($originalRecursiveTriggers === 1 ? 'ON' : 'OFF'));
        }
    }

    public function test_file_size_mime_name_extension_and_hash_constraints_are_enforced(): void
    {
        $message = $this->createPrivateMessage();
        $maximumBytes = 20 * 1024 * 1024;
        $maxSized = PrivateMessageAttachment::query()->create(array_replace(
            $this->attachmentAttributes($message),
            ['byte_size' => $maximumBytes],
        ));
        $this->assertSame($maximumBytes, $maxSized->byte_size);

        foreach ([0, -1, $maximumBytes + 1] as $invalidSize) {
            $this->assertQueryRejected(fn () => DB::table('private_message_attachments')->insert(
                array_replace($this->rawAttachmentRow($message->id), ['byte_size' => $invalidSize]),
            ));
        }

        $limits = [
            'storage_disk' => 40,
            'storage_key' => 512,
            'original_name' => 255,
            'detected_mime_type' => 127,
            'extension' => 16,
        ];
        foreach ($limits as $field => $limit) {
            DB::table('private_message_attachments')->insert(array_replace(
                $this->rawAttachmentRow($message->id),
                [$field => str_repeat('x', $limit)],
            ));
            $this->assertQueryRejected(fn () => DB::table('private_message_attachments')->insert(array_replace(
                $this->rawAttachmentRow($message->id),
                [$field => str_repeat('x', $limit + 1)],
            )));
        }

        foreach (['original_name', 'detected_mime_type', 'extension', 'storage_key'] as $field) {
            $this->assertQueryRejected(fn () => DB::table('private_message_attachments')->insert(array_replace(
                $this->rawAttachmentRow($message->id),
                [$field => "valid\0invalid"],
            )));
        }

        foreach ([str_repeat('a', 63), str_repeat('g', 64), str_repeat('A', 64)] as $invalidHash) {
            $this->assertQueryRejected(fn () => DB::table('private_message_attachments')->insert(array_replace(
                $this->rawAttachmentRow($message->id),
                ['sha256' => $invalidHash],
            )));
        }
    }

    public function test_unscanned_attachments_cannot_be_marked_clean_or_transitioned(): void
    {
        $message = $this->createPrivateMessage();
        $attachment = PrivateMessageAttachment::query()->create($this->attachmentAttributes($message));
        $this->assertSame('pending', $attachment->scan_status);

        $directCleanRow = $this->rawAttachmentRow($message->id);
        $directCleanRow['scan_status'] = 'clean';
        $this->assertQueryRejected(fn () => DB::table('private_message_attachments')->insert($directCleanRow));

        $this->assertQueryRejected(fn () => DB::table('private_message_attachments')
            ->where('id', $attachment->id)->update(['scan_status' => 'clean']));
        $this->assertSame('pending', DB::table('private_message_attachments')
            ->where('id', $attachment->id)->value('scan_status'));
        $this->assertDatabaseCount('private_message_attachments', 1);
    }

    public function test_attachment_metadata_cannot_be_updated_or_deleted_by_direct_sql_or_eloquent(): void
    {
        $message = $this->createPrivateMessage();
        $attachment = PrivateMessageAttachment::query()->create($this->attachmentAttributes($message));
        $original = (array) DB::table('private_message_attachments')->where('id', $attachment->id)->first();

        $this->assertQueryRejected(fn () => DB::table('private_message_attachments')
            ->where('id', $attachment->id)->update(['original_name' => 'tampered.pdf']));
        $this->assertQueryRejected(fn () => DB::table('private_message_attachments')
            ->where('id', $attachment->id)->delete());
        $this->assertSame($original, (array) DB::table('private_message_attachments')->where('id', $attachment->id)->first());

        try {
            $attachment->update(['original_name' => 'tampered.pdf']);
            $this->fail('Eloquent updates must not mutate canonical attachment metadata.');
        } catch (LogicException) {
            $this->assertSame($original, (array) DB::table('private_message_attachments')->where('id', $attachment->id)->first());
        }

        try {
            $attachment->delete();
            $this->fail('Eloquent deletes must not remove canonical attachment history.');
        } catch (LogicException) {
            $this->assertDatabaseCount('private_message_attachments', 1);
        }
    }

    private function createPrivateMessage(): PrivateMessage
    {
        $first = User::factory()->create();
        $second = User::factory()->create();
        $participants = [(int) $first->id, (int) $second->id];
        sort($participants);

        $conversation = PrivateConversation::query()->create([
            'participant_low_id' => $participants[0],
            'participant_high_id' => $participants[1],
        ]);

        return PrivateMessage::query()->create([
            'private_conversation_id' => $conversation->id,
            'sender_user_id' => $first->id,
            'body' => 'Canonical attachment schema test message.',
            'idempotency_key' => (string) Str::uuid(),
        ]);
    }

    private function attachmentAttributes(PrivateMessage $message): array
    {
        return [
            'private_message_id' => $message->id,
            'storage_disk' => 'private',
            'storage_key' => 'private-message-attachments/'.Str::uuid().'.pdf',
            'original_name' => 'report.pdf',
            'detected_mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'byte_size' => 123,
            'sha256' => hash('sha256', 'sample-file-bytes'),
        ];
    }

    private function rawAttachmentRow(int $messageId): array
    {
        return [
            'public_id' => (string) Str::uuid(),
            'private_message_id' => $messageId,
            'storage_disk' => 'private',
            'storage_key' => 'private-message-attachments/'.Str::uuid().'.bin',
            'original_name' => 'sample.bin',
            'detected_mime_type' => 'application/octet-stream',
            'extension' => 'bin',
            'byte_size' => 123,
            'sha256' => hash('sha256', 'sample-file-bytes'),
            'scan_status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    private function assertQueryRejected(callable $write): void
    {
        try {
            $write();
            $this->fail('The SQL write should have been rejected.');
        } catch (QueryException) {
            // The caller checks persisted state where appropriate.
        }
    }

    private function sqliteUniqueIndexColumns(string $table): array
    {
        $columns = [];
        foreach (DB::select("PRAGMA index_list('{$table}')") as $index) {
            if ((int) $index->unique !== 1) {
                continue;
            }
            $columns[] = collect(DB::select("PRAGMA index_info('{$index->name}')"))
                ->sortBy('seqno')->pluck('name')->values()->all();
        }

        return $columns;
    }

    private function sqliteIndexColumns(string $table): array
    {
        $columns = [];
        foreach (DB::select("PRAGMA index_list('{$table}')") as $index) {
            $columns[] = collect(DB::select("PRAGMA index_info('{$index->name}')"))
                ->sortBy('seqno')->pluck('name')->values()->all();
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

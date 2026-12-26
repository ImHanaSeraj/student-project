<?php

namespace Tests\Feature;

use App\Models\AcademicGroup;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\MessageAttachment;
use App\Models\Proposal;
use App\Models\User;
use App\Services\Messaging\RelationshipLifecycleService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Tests\TestCase;
use Throwable;

/** Uses Laravel's Migrator against a disposable SQLite file, never the project database. */
class CanonicalPrivateMessageAttachmentMigrationTest extends TestCase
{
    private string $temporaryDirectory;
    private string $databasePath;
    private string $legacyMigrationPath;
    private array $originalEnvironment = [];
    private array $originalConfig = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->temporaryDirectory = sys_get_temp_dir().'/canonical-attachment-migration-'.bin2hex(random_bytes(8));
        if (! mkdir($this->temporaryDirectory, 0700, true)) {
            throw new \RuntimeException('Unable to create the isolated attachment migration directory.');
        }
        $this->databasePath = $this->temporaryDirectory.'/attachment-migration.sqlite';
        if (! touch($this->databasePath)) {
            throw new \RuntimeException('Unable to create the isolated attachment SQLite database.');
        }
        $this->legacyMigrationPath = $this->temporaryDirectory.'/pre-attachment-migrations';
        if (! mkdir($this->legacyMigrationPath, 0700, true)) {
            throw new \RuntimeException('Unable to create the isolated migration source directory.');
        }

        $this->originalConfig = [
            'database.default' => config('database.default'),
            'database.connections.sqlite.database' => config('database.connections.sqlite.database'),
            'database.connections.sqlite.url' => config('database.connections.sqlite.url'),
            'database.connections.sqlite.foreign_key_constraints' => config('database.connections.sqlite.foreign_key_constraints'),
        ];
        $this->setEnvironment('DB_CONNECTION', 'sqlite');
        $this->setEnvironment('DB_DATABASE', $this->databasePath);
        $this->setEnvironment('DB_URL', '');

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => $this->databasePath,
            'database.connections.sqlite.url' => null,
            'database.connections.sqlite.foreign_key_constraints' => true,
        ]);
        DB::purge('sqlite');

        $this->assertSame('sqlite', DB::connection()->getDriverName());
        $this->assertSame($this->databasePath, config('database.connections.sqlite.database'));
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
        $this->assertSame(0, Artisan::call('migrate:install', ['--database' => 'sqlite']));
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        DB::purge('sqlite');

        foreach (glob($this->temporaryDirectory.'/*') ?: [] as $path) {
            if (is_dir($path)) {
                foreach (glob($path.'/*') ?: [] as $child) {
                    @unlink($child);
                }
                @rmdir($path);
            } else {
                @unlink($path);
            }
        }
        @rmdir($this->temporaryDirectory);

        config($this->originalConfig);
        $this->restoreEnvironment();
        parent::tearDown();
    }

    public function test_real_migrator_installs_canonical_table_without_changing_legacy_schema_or_rows(): void
    {
        $this->runAllPreAttachmentMigrations();
        $legacyAttachment = $this->createLegacyAttachmentFixture();
        $legacySchemaBefore = $this->legacyMessagingSchemaSnapshot();
        $legacyRowsBefore = $this->legacyMessagingRowsSnapshot();

        [$exitCode, $output] = $this->runCanonicalAttachmentMigration();

        $this->assertSame(0, $exitCode, $output);
        $this->assertTrue(Schema::hasTable('private_message_attachments'));
        $this->assertSame($legacySchemaBefore, $this->legacyMessagingSchemaSnapshot());
        $this->assertSame($legacyRowsBefore, $this->legacyMessagingRowsSnapshot());
        $this->assertDatabaseHas('message_attachments', ['id' => $legacyAttachment->id]);
        $this->assertDatabaseHas('migrations', ['migration' => $this->attachmentMigrationName()]);
    }

    public function test_real_migrator_rolls_back_only_the_attachment_migration_and_preserves_legacy_rows(): void
    {
        $this->runAllPreAttachmentMigrations();
        $legacyAttachment = $this->createLegacyAttachmentFixture();
        $legacySchemaBefore = $this->legacyMessagingSchemaSnapshot();
        $legacyRowsBefore = $this->legacyMessagingRowsSnapshot();

        [$upExitCode, $upOutput] = $this->runCanonicalAttachmentMigration();
        $this->assertSame(0, $upExitCode, $upOutput);
        $this->assertTrue(Schema::hasTable('private_message_attachments'));
        $this->assertDatabaseHas('migrations', ['migration' => $this->attachmentMigrationName()]);

        [$rollbackExitCode, $rollbackOutput] = $this->rollbackCanonicalAttachmentMigration();

        $this->assertSame(0, $rollbackExitCode, $rollbackOutput);
        $this->assertFalse(Schema::hasTable('private_message_attachments'));
        $this->assertDatabaseMissing('migrations', ['migration' => $this->attachmentMigrationName()]);
        $this->assertSame($legacySchemaBefore, $this->legacyMessagingSchemaSnapshot());
        $this->assertSame($legacyRowsBefore, $this->legacyMessagingRowsSnapshot());
        $this->assertDatabaseHas('message_attachments', ['id' => $legacyAttachment->id]);
    }

    public function test_real_migrator_rolls_back_scan_attempt_schema_without_dropping_canonical_or_legacy_tables(): void
    {
        $this->runAllPreAttachmentMigrations();
        $legacyAttachment = $this->createLegacyAttachmentFixture();
        $legacySchemaBefore = $this->legacyMessagingSchemaSnapshot();
        $legacyRowsBefore = $this->legacyMessagingRowsSnapshot();

        [$attachmentExitCode, $attachmentOutput] = $this->runCanonicalAttachmentMigration();
        $this->assertSame(0, $attachmentExitCode, $attachmentOutput);

        [$scanExitCode, $scanOutput] = $this->runCanonicalAttachmentScanMigration();
        $this->assertSame(0, $scanExitCode, $scanOutput);
        $this->assertTrue(Schema::hasTable('private_message_attachment_scan_results'));
        $this->assertTrue(Schema::hasTable('private_message_attachments'));

        [$rollbackExitCode, $rollbackOutput] = $this->rollbackCanonicalAttachmentScanMigration();

        $this->assertSame(0, $rollbackExitCode, $rollbackOutput);
        $this->assertFalse(Schema::hasTable('private_message_attachment_scan_results'));
        $this->assertTrue(Schema::hasTable('private_message_attachments'));
        $this->assertDatabaseMissing('migrations', ['migration' => $this->attachmentScanMigrationName()]);
        $this->assertSame($legacySchemaBefore, $this->legacyMessagingSchemaSnapshot());
        $this->assertSame($legacyRowsBefore, $this->legacyMessagingRowsSnapshot());
        $this->assertDatabaseHas('message_attachments', ['id' => $legacyAttachment->id]);
    }

    public function test_real_migrator_rolls_back_all_attachment_ddl_after_a_controlled_trigger_collision(): void
    {
        $this->runAllPreAttachmentMigrations();
        $legacyAttachment = $this->createLegacyAttachmentFixture();
        $legacySchemaBefore = $this->legacyMessagingSchemaSnapshot();
        $legacyRowsBefore = $this->legacyMessagingRowsSnapshot();

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER private_message_attachments_conflict_insert_guard
            BEFORE INSERT ON users
            BEGIN
                SELECT 1;
            END
        SQL);
        $preexistingTriggerSql = DB::table('sqlite_master')->where('type', 'trigger')
            ->where('name', 'private_message_attachments_conflict_insert_guard')->value('sql');
        $this->assertNotEmpty($preexistingTriggerSql);

        [$exitCode, $output] = $this->runCanonicalAttachmentMigration();

        $this->assertNotSame(0, $exitCode, 'The controlled SQLite trigger-name collision must fail the migration. '.$output);
        $this->assertStringContainsString('private_message_attachments_conflict_insert_guard', strtolower($output));
        $this->assertFalse(Schema::hasTable('private_message_attachments'));
        $this->assertSame([], DB::select(
            "SELECT name FROM sqlite_master WHERE type = 'index' AND tbl_name = 'private_message_attachments'",
        ));
        $this->assertSame([], DB::select(
            "SELECT name FROM sqlite_master WHERE type = 'trigger' AND tbl_name = 'private_message_attachments'",
        ));
        $this->assertSame($preexistingTriggerSql, DB::table('sqlite_master')->where('type', 'trigger')
            ->where('name', 'private_message_attachments_conflict_insert_guard')->value('sql'));
        $this->assertSame(0, DB::table('migrations')->where('migration', $this->attachmentMigrationName())->count());

        $this->assertSame($legacySchemaBefore, $this->legacyMessagingSchemaSnapshot());
        $this->assertSame($legacyRowsBefore, $this->legacyMessagingRowsSnapshot());
        $this->assertDatabaseHas('message_attachments', ['id' => $legacyAttachment->id]);
    }

    private function runAllPreAttachmentMigrations(): void
    {
        $targets = [
            '2026_12_31_000400_create_private_message_attachments_table.php',
            $this->attachmentScanMigrationName().'.php',
        ];
        foreach (glob(database_path('migrations').'/*.php') ?: [] as $migrationFile) {
            if (in_array(basename($migrationFile), $targets, true)) {
                continue;
            }

            $copiedPath = $this->legacyMigrationPath.'/'.basename($migrationFile);
            if (! copy($migrationFile, $copiedPath)) {
                throw new \RuntimeException('Unable to stage a pre-attachment migration in the disposable directory.');
            }
        }

        $exitCode = Artisan::call('migrate', [
            '--database' => 'sqlite',
            '--path' => [$this->legacyMigrationPath],
            '--realpath' => true,
            '--force' => true,
        ]);
        $this->assertSame(0, $exitCode, Artisan::output());
        $this->assertSame(1, (int) DB::selectOne('PRAGMA foreign_keys')->foreign_keys);
    }

    private function runCanonicalAttachmentScanMigration(): array
    {
        $path = database_path('migrations/'.$this->attachmentScanMigrationName().'.php');
        $this->assertFileExists($path);

        try {
            $exitCode = Artisan::call('migrate', [
                '--database' => 'sqlite',
                '--path' => [$path],
                '--realpath' => true,
                '--force' => true,
            ]);
            $output = Artisan::output();
        } catch (Throwable $exception) {
            $exitCode = 1;
            $output = $exception->getMessage().' '.Artisan::output();
        }

        return [$exitCode, strtolower($output)];
    }

    private function rollbackCanonicalAttachmentScanMigration(): array
    {
        $path = database_path('migrations/'.$this->attachmentScanMigrationName().'.php');
        $this->assertFileExists($path);

        try {
            $exitCode = Artisan::call('migrate:rollback', [
                '--database' => 'sqlite',
                '--path' => [$path],
                '--realpath' => true,
                '--step' => 1,
                '--force' => true,
            ]);
            $output = Artisan::output();
        } catch (Throwable $exception) {
            $exitCode = 1;
            $output = $exception->getMessage().' '.Artisan::output();
        }

        return [$exitCode, strtolower($output)];
    }

    private function rollbackCanonicalAttachmentMigration(): array
    {
        $path = database_path('migrations/'.$this->attachmentMigrationName().'.php');
        $this->assertFileExists($path);

        try {
            $exitCode = Artisan::call('migrate:rollback', [
                '--database' => 'sqlite',
                '--path' => [$path],
                '--realpath' => true,
                '--step' => 1,
                '--force' => true,
            ]);
            $output = Artisan::output();
        } catch (Throwable $exception) {
            $exitCode = 1;
            $output = $exception->getMessage().' '.Artisan::output();
        }

        return [$exitCode, strtolower($output)];
    }

    private function runCanonicalAttachmentMigration(): array
    {
        $path = database_path('migrations/'.$this->attachmentMigrationName().'.php');
        $this->assertFileExists($path);

        try {
            $exitCode = Artisan::call('migrate', [
                '--database' => 'sqlite',
                '--path' => [$path],
                '--realpath' => true,
                '--force' => true,
            ]);
            $output = Artisan::output();
        } catch (Throwable $exception) {
            $exitCode = 1;
            $output = $exception->getMessage().' '.Artisan::output();
        }

        return [$exitCode, strtolower($output)];
    }

    private function attachmentMigrationName(): string
    {
        return '2026_12_31_000400_create_private_message_attachments_table';
    }

    private function attachmentScanMigrationName(): string
    {
        return '2026_12_31_000500_create_private_message_attachment_scan_results_table';
    }

    private function createLegacyAttachmentFixture(): MessageAttachment
    {
        $group = AcademicGroup::query()->create([
            'name' => 'Canonical attachment preservation '.Str::uuid(),
            'is_active' => true,
        ]);
        $student = $this->createUser(['student'], $group);
        $supervisor = $this->createUser(['supervisor'], $group);
        $proposal = Proposal::query()->create([
            'student_id' => $student->id,
            'supervisor_id' => $supervisor->id,
            'academic_group_id' => $group->id,
            'title' => 'Legacy attachment preservation fixture',
            'project_description' => 'Fixture only.',
            'methodology' => 'Fixture method.',
            'status' => 'draft',
        ]);

        $relationship = app(RelationshipLifecycleService::class)
            ->reconcileProposal($proposal)
            ->firstWhere('relationship_type', 'student_supervisor');
        $this->assertNotNull($relationship);

        $conversation = Conversation::query()
            ->where('relationship_instance_id', $relationship->id)
            ->firstOrFail();
        $message = Message::query()->create([
            'conversation_id' => $conversation->id,
            'sender_user_id' => $student->id,
            'body' => 'Legacy attachment remains unchanged.',
            'idempotency_key' => (string) Str::uuid(),
        ]);

        return MessageAttachment::query()->create([
            'message_id' => $message->id,
            'conversation_id' => $conversation->id,
            'owner_user_id' => $student->id,
            'storage_disk' => 'private',
            'storage_key' => 'message-attachments/'.Str::uuid().'.pdf',
            'original_name' => 'legacy-report.pdf',
            'detected_mime_type' => 'application/pdf',
            'extension' => 'pdf',
            'byte_size' => 128,
            'sha256' => hash('sha256', 'legacy-fixture-file'),
        ]);
    }

    private function createUser(array $roles, AcademicGroup $group): User
    {
        return User::query()->create([
            'name' => 'Canonical attachment migration fixture',
            'email' => 'canonical-attachment-'.Str::uuid().'@example.test',
            'password' => bcrypt('test-only-password'),
            'role' => $roles[0],
            'roles' => $roles,
            'academic_group' => $group->name,
            'academic_group_id' => $group->id,
            'is_active' => true,
        ]);
    }

    private function legacyMessagingSchemaSnapshot(): array
    {
        return DB::table('sqlite_master')
            ->select(['type', 'name', 'tbl_name', 'sql'])
            ->whereIn('tbl_name', ['conversations', 'conversation_members', 'messages', 'message_attachments'])
            ->orderBy('type')
            ->orderBy('tbl_name')
            ->orderBy('name')
            ->get()
            ->map(fn (object $row): array => [
                'type' => (string) $row->type,
                'name' => (string) $row->name,
                'tbl_name' => (string) $row->tbl_name,
                'sql' => $row->sql === null ? null : (string) $row->sql,
            ])
            ->all();
    }

    private function legacyMessagingRowsSnapshot(): array
    {
        $tables = ['conversations', 'conversation_members', 'messages', 'message_attachments'];
        $rows = [];
        foreach ($tables as $table) {
            $rows[$table] = DB::table($table)->orderBy('rowid')
                ->get()->map(fn (object $row): array => (array) $row)->all();
        }

        return $rows;
    }

    private function setEnvironment(string $key, string $value): void
    {
        $this->originalEnvironment[$key] = [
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

    private function restoreEnvironment(): void
    {
        foreach ($this->originalEnvironment as $key => $original) {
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

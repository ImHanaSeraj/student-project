<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;
use Throwable;

/** Exercises each new migration's DDL rollback on its own temporary SQLite file. */
class CanonicalSchemaMigrationRollbackTest extends TestCase
{
    private string $temporaryDirectory;
    private string $databasePath;
    private array $originalEnvironment = [];
    private array $originalConfig = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->temporaryDirectory = sys_get_temp_dir().'/canonical-schema-ddl-'.bin2hex(random_bytes(8));
        if (! mkdir($this->temporaryDirectory, 0700, true)) {
            throw new \RuntimeException('Unable to create the isolated SQLite test directory.');
        }
        $this->databasePath = $this->temporaryDirectory.'/migration-failure.sqlite';
        if (! touch($this->databasePath)) {
            throw new \RuntimeException('Unable to create the isolated SQLite database file.');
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

    public function test_public_id_migration_rolls_back_added_column_when_unique_index_creation_fails(): void
    {
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name TEXT NOT NULL)');
        DB::statement('CREATE INDEX users_public_id_unique ON users (name)');

        $failure = $this->runMigrationAndCaptureFailure('2026_12_31_000000_add_public_id_to_users_table.php');
        $this->assertStringContainsString('users_public_id_unique', strtolower($failure));
        $this->assertFalse(Schema::hasColumn('users', 'public_id'));
        $this->assertTrue($this->indexExists('users_public_id_unique'));
        $this->assertMigrationNotRecorded('2026_12_31_000000_add_public_id_to_users_table');
    }

    public function test_private_conversation_migration_rolls_back_table_when_trigger_creation_fails(): void
    {
        $this->createUsersTable();
        DB::statement(<<<'SQL'
            CREATE TRIGGER private_conversations_conflict_insert_guard
            BEFORE INSERT ON users
            BEGIN
                SELECT 1;
            END
        SQL);

        $failure = $this->runMigrationAndCaptureFailure('2026_12_31_000100_create_private_conversations_table.php');
        $this->assertStringContainsString('private_conversations_conflict_insert_guard', strtolower($failure));
        $this->assertFalse(Schema::hasTable('private_conversations'));
        $this->assertTrue($this->triggerExists('private_conversations_conflict_insert_guard'));
        $this->assertMigrationNotRecorded('2026_12_31_000100_create_private_conversations_table');
    }

    public function test_legacy_sources_migration_rolls_back_table_and_index_when_trigger_creation_fails(): void
    {
        $this->createUsersTable();
        DB::statement('CREATE TABLE private_conversations (id INTEGER PRIMARY KEY, participant_low_id INTEGER, participant_high_id INTEGER)');
        DB::statement('CREATE TABLE relationship_instances (id INTEGER PRIMARY KEY, participant_low_id INTEGER, participant_high_id INTEGER)');
        DB::statement('CREATE TABLE conversations (id INTEGER PRIMARY KEY, relationship_instance_id INTEGER)');
        DB::statement(<<<'SQL'
            CREATE TRIGGER private_conversation_legacy_sources_match_insert
            BEFORE INSERT ON users
            BEGIN
                SELECT 1;
            END
        SQL);

        $failure = $this->runMigrationAndCaptureFailure('2026_12_31_000200_create_private_conversation_legacy_sources_table.php');
        $this->assertStringContainsString('private_conversation_legacy_sources_match_insert', strtolower($failure));
        $this->assertFalse(Schema::hasTable('private_conversation_legacy_sources'));
        $this->assertFalse($this->indexExists('private_conversation_legacy_sources_private_idx'));
        $this->assertTrue($this->triggerExists('private_conversation_legacy_sources_match_insert'));
        $this->assertMigrationNotRecorded('2026_12_31_000200_create_private_conversation_legacy_sources_table');
    }

    public function test_private_messages_migration_rolls_back_table_and_indexes_when_trigger_creation_fails(): void
    {
        $this->createUsersTable();
        DB::statement('CREATE TABLE private_conversations (id INTEGER PRIMARY KEY)');
        DB::statement(<<<'SQL'
            CREATE TRIGGER private_messages_member_insert_guard
            BEFORE INSERT ON users
            BEGIN
                SELECT 1;
            END
        SQL);

        $failure = $this->runMigrationAndCaptureFailure('2026_12_31_000300_create_private_messages_table.php');
        $this->assertStringContainsString('private_messages_member_insert_guard', strtolower($failure));
        $this->assertFalse(Schema::hasTable('private_messages'));
        $this->assertFalse($this->indexExists('private_messages_conversation_page_idx'));
        $this->assertFalse($this->indexExists('private_messages_sender_idx'));
        $this->assertTrue($this->triggerExists('private_messages_member_insert_guard'));
        $this->assertMigrationNotRecorded('2026_12_31_000300_create_private_messages_table');
    }

    private function runMigrationAndCaptureFailure(string $filename): string
    {
        $path = database_path('migrations/'.$filename);
        $this->assertFileExists($path);

        $failureText = '';
        try {
            $exitCode = Artisan::call('migrate', [
                '--database' => 'sqlite',
                '--path' => [$path],
                '--realpath' => true,
                '--force' => true,
            ]);
            $failureText = Artisan::output();
            $this->assertNotSame(0, $exitCode, 'The controlled DDL collision must fail the migration.');
        } catch (Throwable $exception) {
            $failureText = $exception->getMessage().' '.Artisan::output();
        }

        return strtolower($failureText);
    }

    private function createUsersTable(): void
    {
        DB::statement('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT NOT NULL, name TEXT NOT NULL)');
    }

    private function indexExists(string $name): bool
    {
        return DB::table('sqlite_master')->where('type', 'index')->where('name', $name)->exists();
    }

    private function triggerExists(string $name): bool
    {
        return DB::table('sqlite_master')->where('type', 'trigger')->where('name', $name)->exists();
    }

    private function assertMigrationNotRecorded(string $name): void
    {
        $this->assertSame(0, DB::table('migrations')->where('migration', $name)->count());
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

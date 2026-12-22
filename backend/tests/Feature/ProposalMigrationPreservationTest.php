<?php

namespace Tests\Feature;

use App\Models\Proposal;
use Illuminate\Database\QueryException;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ProposalMigrationPreservationTest extends TestCase
{
    private string $originalConnection;

    protected function setUp(): void
    {
        parent::setUp();

        $this->originalConnection = (string) config('database.default');
        config([
            'database.connections.proposal_migration_sqlite' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'database.default' => 'proposal_migration_sqlite',
        ]);
        DB::purge('proposal_migration_sqlite');
        DB::connection()->getPdo();

        $this->createPreMigrationSchema();
    }

    protected function tearDown(): void
    {
        DB::disconnect('proposal_migration_sqlite');
        DB::purge('proposal_migration_sqlite');
        config(['database.default' => $this->originalConnection]);

        parent::tearDown();
    }

    public function test_sqlite_migration_preserves_every_legacy_column_and_record_and_enforces_unique_codes(): void
    {
        $legacyColumns = Schema::getColumnListing('proposals');
        $before = DB::table('proposals')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        $this->assertCount(2, $before);
        $executedSql = [];
        DB::connection()->listen(function ($query) use (&$executedSql): void {
            $executedSql[] = $query->sql;
        });

        $migration = require base_path('database/migrations/2026_12_22_000000_add_official_form_fields_and_tracking_to_proposals.php');
        $migration->up();

        $afterColumns = Schema::getColumnListing('proposals');
        $destructiveRebuildSql = array_filter($executedSql, fn (string $sql): bool =>
            str_contains(strtolower($sql), '__temp__proposals')
            || preg_match('/drop\\s+table\\s+["`]?proposals/i', $sql) === 1
        );
        $this->assertSame([], array_values($destructiveRebuildSql), 'The migration must not rebuild/drop the SQLite proposals table.');
        foreach ($legacyColumns as $column) {
            $this->assertContains($column, $afterColumns, "Legacy column {$column} was lost.");
        }
        foreach (['academic_group_id', 'academic_semester', 'academic_year', 'tracking_code'] as $column) {
            $this->assertContains($column, $afterColumns);
        }

        $after = DB::table('proposals')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();
        $this->assertCount(count($before), $after, 'The migration must not lose or create old proposal rows.');
        foreach ($before as $index => $rowBefore) {
            foreach ($legacyColumns as $column) {
                $this->assertSame($rowBefore[$column], $after[$index][$column], "Legacy value {$column} changed for proposal {$rowBefore['id']}.");
            }
            $this->assertMatchesRegularExpression('/^SP-[A-Z0-9]{12}$/', $after[$index]['tracking_code']);
        }
        $this->assertSame(1, (int) $after[0]['academic_group_id']);
        $this->assertNull($after[1]['academic_group_id'], 'Conflicting legacy group references must remain unresolved.');
        $this->assertCount(2, array_unique(array_column($after, 'tracking_code')));

        $foreignKeys = DB::select('PRAGMA foreign_key_list("proposals")');
        $this->assertContains('academic_group_id', array_map(fn ($row) => $row->from, $foreignKeys));
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));

        $created = Proposal::create([
            'student_id' => 1,
            'supervisor_id' => 2,
            'academic_group_id' => 1,
            'title' => 'New row after migration',
            'project_description' => 'A newly created proposal row.',
            'methodology' => 'Test method',
        ]);
        $this->assertMatchesRegularExpression('/^SP-[A-Z0-9]{12}$/', $created->tracking_code);
        $this->assertNotContains($created->tracking_code, array_column($after, 'tracking_code'));

        $duplicateRejected = false;
        try {
            DB::table('proposals')->insert([
                'student_id' => 1,
                'supervisor_id' => 2,
                'academic_group_id' => 1,
                'title' => 'Duplicate code must fail',
                'project_description' => 'Duplicate code attempt.',
                'methodology' => 'Test method',
                'tracking_code' => $created->tracking_code,
            ]);
        } catch (QueryException) {
            $duplicateRejected = true;
        }
        $this->assertTrue($duplicateRejected, 'The unique index must reject duplicate tracking codes.');
        $this->assertSame(3, DB::table('proposals')->count());
    }

    public function test_administrative_history_migration_preserves_existing_rows_and_restricts_case_deletion(): void
    {
        $beforeColumns = Schema::getColumnListing('proposals');
        $beforeRows = DB::table('proposals')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();

        $migration = require base_path('database/migrations/2026_12_23_000000_create_proposal_industry_events_table.php');
        $migration->up();

        $this->assertTrue(Schema::hasTable('proposal_industry_events'));
        $this->assertSame($beforeColumns, Schema::getColumnListing('proposals'));
        $this->assertSame($beforeRows, DB::table('proposals')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all());
        $this->assertFalse(Schema::hasColumn('proposal_industry_events', 'updated_at'));

        DB::table('proposal_industry_events')->insert([
            'proposal_id' => 1,
            'actor_name' => 'Historical Liaison',
            'event_type' => 'follow_up',
            'title' => 'Preserved follow-up',
            'occurred_at' => '2026-12-01 09:00:00',
            'created_at' => '2026-12-01 09:00:00',
        ]);

        $blocked = false;
        try {
            DB::table('proposals')->where('id', 1)->delete();
        } catch (QueryException) {
            $blocked = true;
        }
        $this->assertTrue($blocked, 'Historical events must restrict deletion of their parent proposal.');
        $this->assertDatabaseHas('proposal_industry_events', ['proposal_id' => 1, 'actor_name' => 'Historical Liaison']);
        $this->assertSame([], DB::select('PRAGMA foreign_key_check'));
    }

    private function createPreMigrationSchema(): void
    {
        Schema::create('academic_groups', function (Blueprint $table): void {
            $table->id();
            $table->string('name')->unique();
        });
        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('academic_group_id')->nullable();
        });
        Schema::create('student_profiles', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->unsignedBigInteger('academic_group_id')->nullable();
        });
        Schema::create('proposals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('supervisor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title');
            $table->text('short_description')->nullable();
            $table->text('objectives')->nullable();
            $table->longText('project_description');
            $table->longText('methodology');
            $table->date('start_date')->nullable();
            $table->date('expected_end_date')->nullable();
            $table->string('beneficiary_community')->nullable();
            $table->longText('required_facilities')->nullable();
            $table->longText('additional_explanations')->nullable();
            $table->string('status')->default('draft');
            $table->string('revision_stage')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        DB::table('academic_groups')->insert([
            ['id' => 1, 'name' => 'Group One'],
            ['id' => 2, 'name' => 'Group Two'],
        ]);
        DB::table('users')->insert([
            ['id' => 1, 'academic_group_id' => 1],
            ['id' => 2, 'academic_group_id' => 1],
            ['id' => 3, 'academic_group_id' => 2],
        ]);
        DB::table('student_profiles')->insert([
            ['id' => 1, 'user_id' => 1, 'academic_group_id' => 1],
            ['id' => 2, 'user_id' => 3, 'academic_group_id' => 1],
        ]);
        DB::table('proposals')->insert([
            [
                'id' => 1,
                'student_id' => 1,
                'supervisor_id' => 2,
                'title' => 'Legacy proposal one',
                'short_description' => 'Legacy summary one',
                'objectives' => 'Legacy objectives one',
                'project_description' => 'Legacy description one',
                'methodology' => 'Legacy method one',
                'start_date' => '2026-01-01',
                'expected_end_date' => '2026-06-01',
                'beneficiary_community' => 'Legacy community one',
                'required_facilities' => 'Legacy facilities one',
                'additional_explanations' => 'Legacy explanation one',
                'status' => 'approved',
                'revision_stage' => null,
                'submitted_at' => '2026-01-01 10:00:00',
                'approved_at' => '2026-02-01 10:00:00',
                'created_at' => '2026-01-01 10:00:00',
                'updated_at' => '2026-02-01 10:00:00',
            ],
            [
                'id' => 2,
                'student_id' => 3,
                'supervisor_id' => 2,
                'title' => 'Legacy proposal two',
                'short_description' => 'Legacy summary two',
                'objectives' => 'Legacy objectives two',
                'project_description' => 'Legacy description two',
                'methodology' => 'Legacy method two',
                'start_date' => '2026-03-01',
                'expected_end_date' => '2026-09-01',
                'beneficiary_community' => 'Legacy community two',
                'required_facilities' => 'Legacy facilities two',
                'additional_explanations' => 'Legacy explanation two',
                'status' => 'revision_requested',
                'revision_stage' => 'supervisor',
                'submitted_at' => '2026-03-01 10:00:00',
                'approved_at' => null,
                'created_at' => '2026-03-01 10:00:00',
                'updated_at' => '2026-03-02 10:00:00',
            ],
        ]);
    }
}

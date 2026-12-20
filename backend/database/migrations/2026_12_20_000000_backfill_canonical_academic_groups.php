<?php

use App\Models\AcademicGroup;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

return new class extends Migration
{
    /**
     * Register all existing assigned names, then attach nullable foreign keys
     * without rewriting or deleting any user's existing group-name values.
     */
    public function up(): void
    {
        $namesByKey = [];
        $schema = DB::getSchemaBuilder();

        foreach (['users', 'student_profiles'] as $table) {
            if (!$schema->hasTable($table) || !$schema->hasColumn($table, 'academic_group')) {
                continue;
            }

            DB::table($table)
                ->whereNotNull('academic_group')
                ->orderBy('id')
                ->chunk(500, function ($rows) use (&$namesByKey) {
                    foreach ($rows as $row) {
                        $name = $row->academic_group;
                        if (is_string($name) && trim($name) !== '') {
                            $namesByKey['group:'.$name] = $name;
                        }
                    }
                });
        }

        $requiredGroup = 'مهندسی حرفه ای نرم افزار';
        $namesByKey['group:'.$requiredGroup] = $requiredGroup;

        $groupIdsByKey = [];
        foreach ($namesByKey as $name) {
            $group = AcademicGroup::query()->where('name', $name)->first();

            if ($group && $group->name !== $name) {
                throw new RuntimeException(
                    "Academic group name collision prevents an exact, data-safe mapping: {$name}"
                );
            }

            if (!$group) {
                $group = AcademicGroup::query()->create([
                    'name' => $name,
                    // Legacy labels alone do not establish that an old group is valid.
                    'is_active' => $name === $requiredGroup,
                ]);
            }

            $groupIdsByKey['group:'.$name] = $group->id;
        }

        foreach (['users', 'student_profiles'] as $table) {
            if (!$schema->hasTable($table) || !$schema->hasColumn($table, 'academic_group')) {
                continue;
            }

            if (!$schema->hasColumn($table, 'academic_group_id')) {
                Schema::table($table, function (Blueprint $blueprint) {
                    $blueprint->foreignId('academic_group_id')
                        ->nullable()
                        ->after('academic_group')
                        ->constrained('academic_groups')
                        ->restrictOnDelete();
                });
            }

            DB::table($table)
                ->whereNotNull('academic_group')
                ->whereNull('academic_group_id')
                ->chunkById(500, function ($rows) use ($table, $groupIdsByKey) {
                    foreach ($rows as $row) {
                        $key = 'group:'.$row->academic_group;
                        if (isset($groupIdsByKey[$key])) {
                            DB::table($table)
                                ->where('id', $row->id)
                                ->whereNull('academic_group_id')
                                ->update(['academic_group_id' => $groupIdsByKey[$key]]);
                        }
                    }
                });
        }
    }

    /**
     * Intentionally retain the added canonical rows, assignments, and foreign
     * keys on rollback; removing them could orphan existing account data.
     */
    public function down(): void
    {
        // Data-preserving migration; no records or schema are removed.
    }
};

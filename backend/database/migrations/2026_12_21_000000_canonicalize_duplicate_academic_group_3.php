<?php

use App\Models\AcademicGroup;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const MAIN_GROUP_ID = 1;
    private const DUPLICATE_GROUP_ID = 3;
    private const MAIN_GROUP_NAME = 'مهندسی حرفه ای نرم افزار';

    /**
     * Make the explicitly identified canonical group active and fold only
     * users/student_profiles academic_group_id references from the known
     * duplicate into it, without changing text fields or deleting group rows.
     */
    public function up(): void
    {
        if (!Schema::hasTable('academic_groups')) {
            throw new \RuntimeException('The academic_groups table must exist before canonicalization.');
        }

        foreach (['users', 'student_profiles'] as $table) {
            if (Schema::hasTable($table) && !Schema::hasColumn($table, 'academic_group_id')) {
                throw new \RuntimeException("The {$table}.academic_group_id relation must exist before canonicalization.");
            }
        }

        DB::transaction(function () {
            $mainGroup = AcademicGroup::query()
                ->whereKey(self::MAIN_GROUP_ID)
                ->lockForUpdate()
                ->first();

            if (!$mainGroup || $mainGroup->name !== self::MAIN_GROUP_NAME) {
                throw new \RuntimeException(
                    'Academic group ID 1 must be exactly «مهندسی حرفه ای نرم افزار»; no group assignments were changed.'
                );
            }

            $duplicateGroup = AcademicGroup::query()
                ->whereKey(self::DUPLICATE_GROUP_ID)
                ->lockForUpdate()
                ->first();

            if (!$mainGroup->is_active) {
                $mainGroup->is_active = true;
                $mainGroup->save();
            }

            if ($duplicateGroup) {
                if (Schema::hasTable('users')) {
                    DB::table('users')
                        ->where('academic_group_id', self::DUPLICATE_GROUP_ID)
                        ->update(['academic_group_id' => self::MAIN_GROUP_ID]);
                }

                if (Schema::hasTable('student_profiles')) {
                    DB::table('student_profiles')
                        ->where('academic_group_id', self::DUPLICATE_GROUP_ID)
                        ->update(['academic_group_id' => self::MAIN_GROUP_ID]);
                }
            }

            // Do not create or alter liaison-to-group links here. Those
            // associations are separate from a user's explicit group ID and
            // require independent confirmation before being remapped.

            if ($duplicateGroup && $duplicateGroup->is_active) {
                $duplicateGroup->is_active = false;
                $duplicateGroup->save();
            }
        });
    }

    /**
     * Keep this data-preserving canonicalization in place on rollback.
     */
    public function down(): void
    {
        // Intentionally empty: reversing IDs could reintroduce inconsistent data.
    }
};

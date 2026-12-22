<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            // The application year/semester belong to a proposal, not to the
            // student's admission-semester profile field.
            $table->foreignId('academic_group_id')->nullable()->constrained('academic_groups')->nullOnDelete();
            $table->unsignedTinyInteger('academic_semester')->nullable();
            $table->unsignedSmallInteger('academic_year')->nullable();
            $table->string('tracking_code', 24)->nullable();
        });

        // Preserve a historical group association only when the canonical
        // profile/account group references agree or only one is available.
        DB::table('proposals')->orderBy('id')->chunkById(500, function ($proposals) {
            foreach ($proposals as $proposal) {
                $profileGroupId = DB::table('student_profiles')->where('user_id', $proposal->student_id)->value('academic_group_id');
                $accountGroupId = DB::table('users')->where('id', $proposal->student_id)->value('academic_group_id');
                if ($profileGroupId && $accountGroupId && (int) $profileGroupId !== (int) $accountGroupId) {
                    continue;
                }
                $groupId = $profileGroupId ?: $accountGroupId;
                if ($groupId) {
                    DB::table('proposals')->where('id', $proposal->id)->update(['academic_group_id' => $groupId]);
                }
            }
        });

        // Keep existing proposals trackable without changing or deleting any
        // historical record. New submissions receive opaque generated codes.
        DB::table('proposals')->orderBy('id')->chunkById(500, function ($proposals) {
            foreach ($proposals as $proposal) {
                DB::table('proposals')
                    ->where('id', $proposal->id)
                    ->update(['tracking_code' => 'SP-'.Str::upper(Str::random(12))]);
            }
        });

        Schema::table('proposals', function (Blueprint $table) {
            $table->unique('tracking_code');
        });
    }

    public function down(): void
    {
        Schema::table('proposals', function (Blueprint $table) {
            $table->dropUnique(['tracking_code']);
            $table->dropConstrainedForeignId('academic_group_id');
            $table->dropColumn(['academic_semester', 'academic_year', 'tracking_code']);
        });
    }
};

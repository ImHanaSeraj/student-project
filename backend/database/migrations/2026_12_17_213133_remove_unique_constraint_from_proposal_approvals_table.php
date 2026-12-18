
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('proposal_approvals', function (Blueprint $table) {
            $table->dropUnique('proposal_stage_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('proposal_approvals', function (Blueprint $table) {
            $table->unique(
                ['proposal_id', 'stage'],
                'proposal_stage_unique'
            );
        });
    }
};

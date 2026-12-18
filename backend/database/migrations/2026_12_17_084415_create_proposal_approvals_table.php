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
        Schema::create('proposal_approvals', function (Blueprint $table) {
            $table->id();

            // Related proposal
            $table->foreignId('proposal_id')
                ->constrained('proposals')
                ->cascadeOnDelete();

            // Reviewer account
            $table->foreignId('reviewer_id')
                ->constrained('users')
                ->restrictOnDelete();

            // Review stage
            $table->enum('stage', [
                'supervisor',
                'department_head',
            ]);

            // Review decision
            $table->enum('decision', [
                'pending',
                'approved',
                'revision_requested',
                'rejected',
            ])->default('pending');

            // Reviewer comments
            $table->longText('comments')->nullable();

            // Review date
            $table->timestamp('reviewed_at')->nullable();

            $table->timestamps();

            // One review record per reviewer and stage
            $table->unique(
                ['proposal_id', 'stage'],
                'proposal_stage_unique'
            );
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('proposal_approvals');
    }
};

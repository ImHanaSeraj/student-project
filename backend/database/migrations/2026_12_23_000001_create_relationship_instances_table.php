<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('relationship_instances', function (Blueprint $table): void {
            $table->id();
            $table->uuid('public_id')->unique();
            $table->string('relationship_type', 50);
            $table->foreignId('participant_low_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('participant_high_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('proposal_id')->constrained('proposals')->restrictOnDelete();
            $table->foreignId('academic_group_id')->nullable()->constrained('academic_groups')->restrictOnDelete();
            $table->foreignId('referral_event_id')->nullable()->constrained('proposal_industry_events')->restrictOnDelete();
            $table->char('source_key', 64);
            $table->unsignedInteger('episode_number');
            $table->timestamp('started_at');
            $table->timestamp('ended_at')->nullable();
            $table->string('end_reason', 80)->nullable();
            $table->json('source_snapshot')->nullable();
            $table->timestamps();

            $table->unique(
                ['source_key', 'episode_number'],
                'relationship_instances_source_episode_unique',
            );
            $table->index(
                ['relationship_type', 'participant_low_id', 'participant_high_id', 'ended_at'],
                'relationship_instances_participants_open_idx',
            );
            $table->index(['proposal_id', 'ended_at'], 'relationship_instances_proposal_open_idx');
            $table->index(['academic_group_id', 'ended_at'], 'relationship_instances_group_open_idx');
        });
    }

    /**
     * Relationship history is permanent. Rolling this migration back must not
     * drop the ledger or erase the episodes recorded in it.
     */
    public function down(): void
    {
        throw new LogicException('Relationship instance history is permanent and cannot be dropped.');
    }
};

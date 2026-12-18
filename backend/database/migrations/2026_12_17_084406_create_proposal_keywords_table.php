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
        Schema::create('proposal_keywords', function (Blueprint $table) {
            $table->id();

            // Related proposal
            $table->foreignId('proposal_id')
                ->constrained('proposals')
                ->cascadeOnDelete();

            // Keyword information
            $table->string('keyword', 100);

            $table->timestamps();

            // Prevent duplicate keywords in one proposal
            $table->unique(['proposal_id', 'keyword']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('proposal_keywords');
    }
};

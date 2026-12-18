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
        Schema::create('proposal_files', function (Blueprint $table) {
            $table->id();

            // Related proposal
            $table->foreignId('proposal_id')
                ->constrained('proposals')
                ->cascadeOnDelete();

            // User who uploaded the file
            $table->foreignId('uploaded_by')
                ->constrained('users')
                ->restrictOnDelete();

            // File information
            $table->string('original_name');
            $table->string('stored_name');
            $table->string('file_path');
            $table->string('mime_type', 150)->nullable();
            $table->unsignedBigInteger('file_size')->nullable();

            // File category
            $table->enum('file_type', [
                'proposal_document',
                'signed_form',
                'attachment',
                'other',
            ])->default('attachment');

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('proposal_files');
    }
};

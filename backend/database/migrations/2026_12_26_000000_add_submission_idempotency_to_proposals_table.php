<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('proposals', function (Blueprint $table): void {
            // Nullable for all existing proposal rows. SQLite permits multiple
            // NULL entries in a unique index, so the incremental migration is safe.
            $table->string('submission_idempotency_key', 36)->nullable();
            $table->char('submission_payload_hash', 64)->nullable();
        });

        Schema::table('proposals', function (Blueprint $table): void {
            $table->unique('submission_idempotency_key');
        });
    }

    public function down(): void
    {
        Schema::table('proposals', function (Blueprint $table): void {
            $table->dropUnique(['submission_idempotency_key']);
            $table->dropColumn(['submission_idempotency_key', 'submission_payload_hash']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException('Canonical messaging schema is supported only on SQLite in this phase.');
        }

        // Laravel's SQLite schema grammar does not wrap migrations in a transaction.
        DB::transaction(function (): void {
            Schema::table('users', function (Blueprint $table): void {
                // Keep this nullable for the staged rollout. Existing accounts are not
                // backfilled here, and legacy writers can still omit the column.
                $table->uuid('public_id')->nullable();
            });

            Schema::table('users', function (Blueprint $table): void {
                $table->unique('public_id', 'users_public_id_unique');
            });
        });
    }

    /**
     * Public identifiers are durable. Rollback must not remove IDs after a later
     * stage has populated them; a failed migration is rolled back transactionally.
     */
    public function down(): void
    {
        throw new LogicException('User public identifiers are forward-only and cannot be dropped.');
    }
};

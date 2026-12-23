<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('internal_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            $table->string('type', 80);
            $table->string('title', 255);
            $table->text('message');
            $table->foreignId('proposal_id')->nullable()->constrained('proposals')->nullOnDelete();
            $table->string('dedupe_key', 190);
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->unique(['recipient_id', 'dedupe_key'], 'internal_notifications_recipient_dedupe_unique');
            $table->index(['recipient_id', 'read_at', 'created_at'], 'internal_notifications_inbox_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('internal_notifications');
    }
};

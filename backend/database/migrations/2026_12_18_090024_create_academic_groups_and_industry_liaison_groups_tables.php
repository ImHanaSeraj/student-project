
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // فهرست گروه‌های آموزشی
        Schema::create('academic_groups', function (Blueprint $table) {
            $table->id();

            $table->string('name')->unique();

            $table->boolean('is_active')->default(true);

            $table->timestamps();
        });

        // ارتباط چندگانه مسئول ارتباط با صنعت و گروه‌های آموزشی
        Schema::create('industry_liaison_academic_group', function (Blueprint $table) {
            $table->id();

            $table->foreignId('industry_liaison_id')
                ->constrained('users')
                ->cascadeOnDelete();

            $table->foreignId('academic_group_id')
                ->constrained('academic_groups')
                ->cascadeOnDelete();

            $table->timestamps();

            $table->unique(
                ['industry_liaison_id', 'academic_group_id'],
                'liaison_academic_group_unique'
            );
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('industry_liaison_academic_group');
        Schema::dropIfExists('academic_groups');
    }
};

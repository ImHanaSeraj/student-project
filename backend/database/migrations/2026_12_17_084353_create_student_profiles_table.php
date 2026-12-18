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
        Schema::create('student_profiles', function (Blueprint $table) {
            $table->id();

            // ارتباط با حساب کاربری
            $table->foreignId('user_id')
                ->unique()
                ->constrained('users')
                ->cascadeOnDelete();

            // اطلاعات دانشجویی
            $table->string('student_id')->unique()->nullable();
            $table->string('academic_group')->nullable();
            $table->string('semester_of_entry')->nullable();
            $table->string('field_of_study')->nullable();
            $table->string('specialization')->nullable();

            // مقطع و وضعیت تحصیلی
            $table->enum('degree_level', [
                'associate',
                'bachelor',
            ])->nullable();

            $table->enum('education_system', [
                'day',
                'evening',
            ])->nullable();

            $table->unsignedSmallInteger('admission_year')->nullable();
            $table->unsignedSmallInteger('completed_credits')->default(0);

            // اطلاعات تماس
            $table->text('postal_address')->nullable();
            $table->string('landline', 20)->nullable();
            $table->string('mobile', 20)->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('student_profiles');
    }
};

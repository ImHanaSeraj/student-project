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
        Schema::create('proposals', function (Blueprint $table) {
            $table->id();

            // Student who submitted the proposal
            $table->foreignId('student_id')
                ->constrained('users')
                ->restrictOnDelete();

            // Assigned project supervisor
            $table->foreignId('supervisor_id')
                ->nullable()
                ->constrained('users')
                ->nullOnDelete();

            // Basic project information
            $table->string('title');
            $table->text('short_description')->nullable();
            $table->text('objectives')->nullable();
            $table->longText('project_description');
            $table->longText('methodology');

            // Project schedule
            $table->date('start_date')->nullable();
            $table->date('expected_end_date')->nullable();

            // Additional project information
            $table->string('beneficiary_community')->nullable();
            $table->longText('required_facilities')->nullable();
            $table->longText('additional_explanations')->nullable();

            // Proposal workflow status
            $table->enum('status', [
                'draft',
                'submitted',
                'supervisor_review',
                'revision_requested',
                'supervisor_approved',
                'department_review',
                'approved',
                'rejected',
            ])->default('draft');

            // Submission and final review dates
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('approved_at')->nullable();

            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('proposals');
    }
};

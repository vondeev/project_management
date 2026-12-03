<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('uat_sessions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('sub_project_id')->nullable();
            $table->foreignId('milestone_id')->nullable()->constrained()->restrictOnDelete();
            $table->enum('type', ['user_acceptance_test', 'operational_trial']);
            $table->string('name');
            $table->text('description')->nullable();
            $table->foreignId('tester_id')->constrained('users')->restrictOnDelete();
            $table->date('start_date')->nullable();
            $table->date('due_date')->nullable();
            $table->date('original_due_date')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->enum('status', ['planned', 'in_progress', 'ready_for_sign_off', 'approved', 'rejected', 'cancelled'])->default('planned');
            $table->foreignId('approver_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('external_approver_name')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('approval_evidence')->nullable();
            $table->text('notes')->nullable();
            $table->text('evaluation_criteria')->nullable();
            $table->unsignedInteger('trial_duration_days')->nullable();
            $table->text('exception_reason')->nullable();
            $table->foreignId('exception_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->foreign(['project_id', 'sub_project_id'])->references(['project_id', 'id'])->on('sub_projects')->restrictOnDelete();
            $table->index(['project_id', 'archived_at', 'status']);
        });
        Schema::create('uat_cases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('uat_id')->constrained('uat_sessions')->restrictOnDelete();
            $table->text('scenario');
            $table->text('expected_result');
            $table->text('actual_result')->nullable();
            $table->foreignId('tester_id')->constrained('users')->restrictOnDelete();
            $table->enum('status', ['not_tested', 'passed', 'failed', 'blocked'])->default('not_tested');
            $table->timestamp('tested_at')->nullable();
            $table->text('evidence')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('linked_task_id')->nullable()->constrained('tasks')->restrictOnDelete();
            $table->boolean('required')->default(true);
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['uat_id', 'archived_at']);
        });
        Schema::create('uat_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('uat_id')->constrained('uat_sessions')->restrictOnDelete();
            $table->foreignId('case_id')->nullable()->constrained('uat_cases')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->string('changed_field', 64);
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('changed_at');
            $table->index(['uat_id', 'changed_at', 'id']);
        });
        Schema::create('uat_results', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('uat_id')->constrained('uat_sessions')->restrictOnDelete();
            $table->foreignId('case_id')->constrained('uat_cases')->restrictOnDelete();
            $table->foreignId('actor_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('tester_id')->constrained('users')->restrictOnDelete();
            $table->enum('status', ['not_tested', 'passed', 'failed', 'blocked']);
            $table->text('actual_result')->nullable();
            $table->timestamp('tested_at');
            $table->text('evidence')->nullable();
            $table->text('notes')->nullable();
            $table->index(['uat_id', 'case_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('uat_results');
        Schema::dropIfExists('uat_histories');
        Schema::dropIfExists('uat_cases');
        Schema::dropIfExists('uat_sessions');
    }
};

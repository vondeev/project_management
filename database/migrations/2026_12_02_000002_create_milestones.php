<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('milestones', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('project_id')->constrained()->restrictOnDelete();
            $table->foreignId('sub_project_id')->nullable();
            $table->string('name');
            $table->text('description')->nullable();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->date('start_date')->nullable();
            $table->date('due_date')->nullable();
            $table->date('original_start_date')->nullable();
            $table->date('original_due_date')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->enum('status', ['pending', 'in_progress', 'ready_for_review', 'completed', 'cancelled'])->default('pending');
            $table->decimal('weight', 12, 4)->default(1);
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->text('notes')->nullable();
            $table->text('evidence')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->foreign(['project_id', 'sub_project_id'])->references(['project_id', 'id'])->on('sub_projects')->restrictOnDelete();
            $table->index(['project_id', 'archived_at', 'status']);
        });
        Schema::create('milestone_task', function (Blueprint $table): void {
            $table->foreignId('milestone_id')->constrained('milestones')->restrictOnDelete();
            $table->foreignId('task_id')->constrained('tasks')->restrictOnDelete();
            $table->boolean('required')->default(true);
            $table->unique(['milestone_id', 'task_id']);
        });
        Schema::create('milestone_histories', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('milestone_id')->constrained('milestones')->restrictOnDelete();
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->string('changed_field', 64);
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('changed_at');
            $table->index(['milestone_id', 'changed_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('milestone_histories');
        Schema::dropIfExists('milestone_task');
        Schema::dropIfExists('milestones');
    }
};

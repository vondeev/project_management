<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->date('start_date')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->date('original_due_date')->nullable();
            $table->text('completion_notes')->nullable();
            $table->text('blocked_reason')->nullable();
            $table->index(['status', 'due_date']);
        });

        Schema::create('task_histories', function (Blueprint $table): void {
            $table->id();
            // Keep audit evidence even when the existing hard-delete endpoint is used.
            $table->unsignedBigInteger('task_id');
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->string('changed_field', 40);
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('changed_at');
            $table->index(['task_id', 'changed_at', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('task_histories');
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropIndex(['status', 'due_date']);
            $table->dropColumn(['start_date', 'started_at', 'original_due_date', 'completion_notes', 'blocked_reason']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['projects', 'sub_projects'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->date('start_date')->nullable();
                $table->date('target_end_date')->nullable();
                $table->date('original_start_date')->nullable();
                $table->date('original_end_date')->nullable();
                $table->date('actual_end_date')->nullable();
                $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
                $table->enum('lifecycle_status', ['planned', 'in_progress', 'on_hold', 'completed', 'cancelled'])->nullable();
                $table->enum('health_status', ['on_track', 'at_risk', 'off_track', 'not_assessed'])->nullable();
                $table->text('health_notes')->nullable();
            });
        }

        Schema::create('project_histories', function (Blueprint $table): void {
            $table->id();
            $table->enum('entity_type', ['project', 'sub_project']);
            // No parent FK: existing hard deletes must retain audit evidence.
            $table->unsignedBigInteger('entity_id');
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->string('changed_field', 50);
            $table->text('old_value')->nullable();
            $table->text('new_value')->nullable();
            $table->text('reason')->nullable();
            $table->timestamp('changed_at');
            $table->index(['entity_type', 'entity_id', 'changed_at', 'id'], 'project_histories_entity_time_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_histories');

        foreach (['projects', 'sub_projects'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('owner_id');
                $table->dropColumn(['start_date', 'target_end_date', 'original_start_date', 'original_end_date',
                    'actual_end_date', 'lifecycle_status', 'health_status', 'health_notes']);
            });
        }
    }
};

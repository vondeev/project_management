<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('uat_evidence', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('uat_id')->constrained('uat_sessions')->restrictOnDelete();
            $table->foreignId('case_id')->nullable()->constrained('uat_cases')->restrictOnDelete();
            $table->foreignId('uploaded_by')->constrained('users')->restrictOnDelete();
            $table->string('disk', 30);
            $table->string('path');
            $table->string('original_name');
            $table->string('mime', 100);
            $table->unsignedBigInteger('size');
            $table->timestamp('created_at');
            $table->index(['uat_id', 'case_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('uat_evidence');
    }
};

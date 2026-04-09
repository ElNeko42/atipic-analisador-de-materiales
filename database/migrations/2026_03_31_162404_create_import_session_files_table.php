<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_session_files', function (Blueprint $table) {
            $table->id();
            $table->foreignId('import_session_id')->constrained()->cascadeOnDelete();
            $table->integer('index', false, true);
            $table->string('file_name');
            $table->json('provider')->nullable();
            $table->json('materials')->nullable();
            $table->json('summary')->nullable();
            $table->string('status');
            $table->text('notes')->nullable();
            $table->unsignedInteger('attempt')->nullable();
            $table->unsignedInteger('max_attempts')->nullable();
            $table->text('error')->nullable();
            $table->string('stored_path')->nullable();
            $table->timestamps();
            $table->timestamp('analyzed_at')->nullable();

            $table->unique(['import_session_id', 'index']);
            $table->unique(['import_session_id', 'file_name']);
            $table->index(['import_session_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_session_files');
    }
};

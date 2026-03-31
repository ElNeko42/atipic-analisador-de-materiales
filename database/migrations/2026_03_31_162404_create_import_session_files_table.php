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
            $table->timestamps();
            $table->timestamp('analyzed_at')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('import_session_files');
    }
};

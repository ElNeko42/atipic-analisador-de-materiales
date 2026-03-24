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
        Schema::create('materials', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('model')->nullable();
            $table->text('description')->nullable();
            $table->string('color')->nullable();
            $table->string('dimensions')->nullable();
            $table->string('unit');
            $table->json('tags')->nullable();
            $table->timestamps();

            $table->unique(['name', 'model', 'color', 'dimensions']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('materials');
    }
};

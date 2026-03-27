<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('chat_tokens_usage', function (Blueprint $table) {
            $table->id('execution_id');
            $table->string('workflow_id', 36);
            $table->string('ref_type', 100);
            $table->string('ref_id', 50);
            $table->string('status', 255);
            $table->integer('completion_tokens')->default(0);
            $table->integer('prompt_tokens')->default(0);
            $table->timestamp('created_at')->useCurrent();
            $table->integer('total_tokens')->storedAs('completion_tokens + prompt_tokens');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('chat_tokens_usage');
    }
};

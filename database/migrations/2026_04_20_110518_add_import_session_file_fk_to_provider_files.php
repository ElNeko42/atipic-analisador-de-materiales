<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('provider_files', function (Blueprint $table) {
            $table->foreign('import_session_file_id')
                ->references('id')->on('import_session_files')
                ->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('provider_files', function (Blueprint $table) {
            $table->dropForeign(['import_session_file_id']);
        });
    }
};

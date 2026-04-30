<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
public function up(): void
{
    Schema::table('import_session_files', function (Blueprint $table) {
        $table->unsignedTinyInteger('binary_fetch_attempts')->default(0);
    });
}

public function down(): void
{
    Schema::table('import_session_files', function (Blueprint $table) {
        $table->dropColumn('binary_fetch_attempts');
    });
}
};

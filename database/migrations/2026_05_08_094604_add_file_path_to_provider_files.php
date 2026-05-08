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
        Schema::table('provider_files', function (Blueprint $table) {
            $table->string('file_path')->nullable()->after('uploaded_at');
        });
    }

    public function down(): void
    {
        Schema::table('provider_files', function (Blueprint $table) {
            $table->dropColumn('file_path');
        });
    }
};

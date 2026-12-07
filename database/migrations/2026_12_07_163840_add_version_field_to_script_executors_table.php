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
        Schema::table('script_executors', function (Blueprint $table) {
            $table->string('version')->nullable()->after('type');
        });
        Schema::table('script_executor_versions', function (Blueprint $table) {
            $table->string('version')->nullable()->after('type');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('script_executors', function (Blueprint $table) {
            $table->dropColumn('version');
        });
        Schema::table('script_executor_versions', function (Blueprint $table) {
            $table->dropColumn('version');
        });
    }
};

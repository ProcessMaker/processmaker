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
            $table->string('base_image')->nullable()->after('type');
            $table->string('base_image_version')->nullable()->after('base_image');
        });
        Schema::table('script_executor_versions', function (Blueprint $table) {
            $table->string('base_image')->nullable()->after('type');
            $table->string('base_image_version')->nullable()->after('base_image');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('script_executors', function (Blueprint $table) {
            $table->dropColumn('base_image');
            $table->dropColumn('base_image_version');
        });
        Schema::table('script_executor_versions', function (Blueprint $table) {
            $table->dropColumn('base_image');
            $table->dropColumn('base_image_version');
        });
    }
};

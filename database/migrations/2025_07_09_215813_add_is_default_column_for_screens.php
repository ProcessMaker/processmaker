<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('screens', function (Blueprint $table): void {
            $table->boolean('is_default')->default(false);
        });
        Schema::table('screen_versions', function (Blueprint $table): void {
            $table->boolean('is_default')->default(false);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('screens', function (Blueprint $table): void {
            $table->dropColumn('is_default');
        });
        Schema::table('screen_versions', function (Blueprint $table): void {
            $table->dropColumn('is_default');
        });
    }
};

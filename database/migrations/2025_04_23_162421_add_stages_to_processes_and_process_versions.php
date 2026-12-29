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
        Schema::table('processes', function (Blueprint $table): void {
            // Add a 'stages' column to store the stages related to the process
            $table->json('stages')->nullable();
        });
        Schema::table('process_versions', function (Blueprint $table): void {
            $table->json('stages')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('processes', function (Blueprint $table): void {
            $table->dropColumn('stages');
        });

        Schema::table('process_versions', function (Blueprint $table): void {
            $table->dropColumn('stages');
        });
    }
};

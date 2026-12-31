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
        Schema::table('process_request_tokens', function (Blueprint $table): void {
            $table->bigInteger('created_at_ms')->nullable();
            $table->bigInteger('completed_at_ms')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('process_request_tokens', function (Blueprint $table): void {
            $table->dropColumn('created_at_ms');
            $table->dropColumn('completed_at_ms');
        });
    }
};

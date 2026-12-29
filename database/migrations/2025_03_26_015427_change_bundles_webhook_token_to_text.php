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
        Schema::table('bundles', function ($table): void {
            $table->text('webhook_token')->nullable()->change();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        // Change the column type back to String
        Schema::table('bundles', function ($table): void {
            $table->string('webhook_token')->change();
        });
    }
};

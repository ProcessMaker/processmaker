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
        Schema::table('encrypted_data', function (Blueprint $table) {
            $table->unsignedInteger('created_by')->nullable()->after('data');
            $table->unsignedInteger('request_id')->nullable()->after('created_by');

            $table->index('created_by');
            $table->index('request_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('encrypted_data', function (Blueprint $table) {
            $table->dropIndex(['created_by']);
            $table->dropIndex(['request_id']);
            $table->dropColumn(['created_by', 'request_id']);
        });
    }
};

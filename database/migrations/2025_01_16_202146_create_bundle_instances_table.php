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
        Schema::create('bundle_instances', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('bundle_id');
            $table->string('instance_url');
            $table->timestamps();

            $table->index(['bundle_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bundle_instances');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        Schema::table('screens', function (Blueprint $table): void {
            $table->text('watchers')->nullable();
        });

        Schema::table('screen_versions', function (Blueprint $table): void {
            $table->text('watchers')->nullable();
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('screen_versions', function (Blueprint $table): void {
            $table->dropColumn('watchers');
        });

        Schema::table('screens', function (Blueprint $table): void {
            $table->dropColumn('watchers');
        });
    }
};

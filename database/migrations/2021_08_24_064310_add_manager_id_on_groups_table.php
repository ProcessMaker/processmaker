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
        Schema::table('groups', function (Blueprint $table): void {
            $table->unsignedInteger('manager_id')
            ->nullable();
            $table->foreign('manager_id', 'groups_manager_id_foreign')
            ->references('id')->on('users')
            ->onDelete('restrict');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('groups', function (Blueprint $table): void {
            $table->dropForeign('groups_manager_id_foreign');
            $table->dropColumn('manager_id');
        });
    }
};

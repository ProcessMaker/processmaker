<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use ProcessMaker\Models\ProcessRequest;

return new class extends Migration {
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        $model = new ProcessRequest();
        Schema::connection($model->getConnectionName())->table('request_user_permissions', function (Blueprint $table): void {
            $table->dropPrimary(['request_id', 'user_id']);
        });
        Schema::connection($model->getConnectionName())->table('request_user_permissions', function (Blueprint $table): void {
            $table->increments('id');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::connection($model->getConnectionName())->table('request_user_permissions', function (Blueprint $table): void {
            $table->dropColumn(['id']);
            $table->primary(['request_id', 'user_id']);
        });
    }
};

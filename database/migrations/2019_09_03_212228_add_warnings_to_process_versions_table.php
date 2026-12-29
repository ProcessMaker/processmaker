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
        Schema::table('process_versions', function (Blueprint $table): void {
            $table->text('warnings')->nullable();
            DB::statement('ALTER TABLE process_versions CHANGE bpmn bpmn MEDIUMTEXT');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('process_versions', function (Blueprint $table): void {
            DB::statement('ALTER TABLE process_versions CHANGE bpmn bpmn TEXT');
            $table->dropColumn('warnings');
        });
    }
};

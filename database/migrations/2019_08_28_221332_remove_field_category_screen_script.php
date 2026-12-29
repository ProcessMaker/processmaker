<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use ProcessMaker\Models\Screen;
use ProcessMaker\Models\ScreenCategory;
use ProcessMaker\Models\Script;
use ProcessMaker\Models\ScriptCategory;

return new class extends Migration {
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up()
    {
        foreach (Script::all() as $script) {
            if ($script->category) {
                $category = ScriptCategory::firstOrCreate(['name' => $script->category]);
                $script->category()->associate($category);
                $script->save();
            }
        }
        foreach (Screen::all() as $screen) {
            if ($screen->category) {
                $category = ScreenCategory::firstOrCreate(['name' => $screen->category]);
                $screen->category()->associate($category);
                $screen->save();
            }
        }
        Schema::table('scripts', function (Blueprint $table): void {
            $table->dropColumn('category');
        });
        Schema::table('script_versions', function (Blueprint $table): void {
            $table->dropColumn('category');
        });

        Schema::table('screens', function (Blueprint $table): void {
            $table->dropColumn('category');
        });
        Schema::table('screen_versions', function (Blueprint $table): void {
            $table->dropColumn('category');
        });
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::table('scripts', function (Blueprint $table): void {
            $table->string('category', '100')->after('status')->nullable()->default(null);
        });
        Schema::table('script_versions', function (Blueprint $table): void {
            $table->string('category', '100')->after('status')->nullable()->default(null);
        });
        Schema::table('screens', function (Blueprint $table): void {
            $table->string('category', '100')->after('status')->nullable()->default(null);
        });
        Schema::table('screen_versions', function (Blueprint $table): void {
            $table->string('category', '100')->after('status')->nullable()->default(null);
        });
        foreach (Script::all() as $script) {
            $category = $script->category()->first();
            !$category ?: $script->category = $category->name;
            $script->save();
        }
        foreach (Screen::all() as $screen) {
            $category = $screen->category()->first();
            !$category ?: $screen->category = $category->name;
            $screen->save();
        }
    }
};

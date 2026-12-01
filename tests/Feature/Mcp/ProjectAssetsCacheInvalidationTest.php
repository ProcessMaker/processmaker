<?php

namespace Tests\Feature\Mcp;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use ProcessMaker\Models\Process;
use ProcessMaker\Models\Screen;
use ProcessMaker\Models\Script;
use Tests\Feature\Shared\RequestHelper;
use Tests\TestCase;

/**
 * Model writes must only invalidate the per-user project assets cache,
 * not rebuild it (which costs several queries on every save).
 */
class ProjectAssetsCacheInvalidationTest extends TestCase
{
    use RequestHelper;

    private function cacheKey(): string
    {
        return 'user_' . $this->user->id . '_project_assets';
    }

    private function actAsAdminWithProjectsPackage(): void
    {
        if (!hasPackage('package-projects')) {
            $this->markTestSkipped('package-projects is not installed.');
        }

        $this->actingAs($this->user);
    }

    private function withLazyProjectAssetsCache(bool $lazy = true): void
    {
        Config::set('package-projects.lazy_project_assets_cache_on_model_save', $lazy);
    }

    /**
     * Capture the queries issued by the cache rebuild (fetchUserProjectAssets):
     * owner/member lookups on `projects` and `project_members`, and the
     * projects/project_assets join.
     *
     * @return array<int, string>
     */
    private function captureProjectQueries(callable $callback): array
    {
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            if (preg_match('/(from|join) `(projects|project_members)`/', $query->sql)) {
                $queries[] = $query->sql;
            }
        });

        $callback();

        return $queries;
    }

    public function testUpdatingAProcessInvalidatesWithoutRebuildingTheCache(): void
    {
        $this->actAsAdminWithProjectsPackage();
        $this->withLazyProjectAssetsCache(true);

        $process = Process::factory()->create();
        Cache::put($this->cacheKey(), ['sentinel'], 3600);

        $queries = $this->captureProjectQueries(function () use ($process): void {
            $process->description = 'Updated description';
            $process->save();
        });

        $this->assertFalse(Cache::has($this->cacheKey()));
        $this->assertSame([], $queries);
    }

    public function testUpdatingAndDeletingAScreenInvalidatesWithoutRebuildingTheCache(): void
    {
        $this->actAsAdminWithProjectsPackage();
        $this->withLazyProjectAssetsCache(true);

        $screen = Screen::factory()->create();
        Cache::put($this->cacheKey(), ['sentinel'], 3600);

        $queries = $this->captureProjectQueries(function () use ($screen): void {
            $screen->description = 'Updated description';
            $screen->save();
        });

        $this->assertFalse(Cache::has($this->cacheKey()));
        $this->assertSame([], $queries);

        Cache::put($this->cacheKey(), ['sentinel'], 3600);

        $queries = $this->captureProjectQueries(function () use ($screen): void {
            $screen->delete();
        });

        $this->assertFalse(Cache::has($this->cacheKey()));
        $this->assertSame([], $queries);
    }

    public function testSavingAScriptInvalidatesWithoutRebuildingTheCache(): void
    {
        $this->actAsAdminWithProjectsPackage();
        $this->withLazyProjectAssetsCache(true);

        $script = Script::factory()->create();
        Cache::put($this->cacheKey(), ['sentinel'], 3600);

        $queries = $this->captureProjectQueries(function () use ($script): void {
            $script->description = 'Updated description';
            $script->save();
        });

        $this->assertFalse(Cache::has($this->cacheKey()));
        $this->assertSame([], $queries);
    }

    public function testLegacyModeEagerlyRebuildsCacheOnProcessUpdate(): void
    {
        $this->actAsAdminWithProjectsPackage();
        $this->withLazyProjectAssetsCache(false);

        $process = Process::factory()->create();

        $queries = $this->captureProjectQueries(function () use ($process): void {
            $process->description = 'Legacy rebuild';
            $process->save();
        });

        $this->assertNotEmpty($queries);
        $this->assertTrue(Cache::has($this->cacheKey()));
    }

    public function testScriptUpdateRebuildsProjectCacheOnceInLegacyMode(): void
    {
        $this->actAsAdminWithProjectsPackage();
        $this->withLazyProjectAssetsCache(false);

        $script = Script::factory()->create();

        $queries = $this->captureProjectQueries(function () use ($script): void {
            $script->description = 'Single rebuild';
            $script->save();
        });

        $this->assertCount(3, $queries, 'Script update must not trigger duplicate cache rebuilds (saving + updating).');
    }
}

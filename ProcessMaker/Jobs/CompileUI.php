<?php

namespace ProcessMaker\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use ProcessMaker\Exception\CompileSassException;
use ProcessMaker\Models\Setting;
use ProcessMaker\Models\User;
use Symfony\Component\HttpKernel\Exception\HttpException;

class CompileUI implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /**
     * The number of times the job may be attempted.
     *
     * @var int
     */
    public $tries = 1;

    public function __construct(public ?int $user_id = null)
    {
    }

    /** Lock auto-expires if a worker dies while compiling (must exceed typical sass run). */
    private const COMPILE_UI_LOCK_SECONDS = 120;

    private const COMPILE_UI_LOCK_KEY = 'compile-ui-filesystem';

    public function handle()
    {
        $lock = Cache::store('landlord')->lock(self::COMPILE_UI_LOCK_KEY, self::COMPILE_UI_LOCK_SECONDS);

        if (!$lock->get()) {
            throw new HttpException(
                503,
                __('UI theme compilation is already in progress. Please try again in a few moments.')
            );
        }

        try {
            $this->runCompileUi();
        } finally {
            $lock->release();
        }
    }

    private function runCompileUi(): void
    {
        $setting = Setting::byKey('css-override');
        if ($setting) {
            $this->writeColors(json_decode($setting->attributesToArray()['config']['variables'], true));
            $this->writeFonts(json_decode($setting->attributesToArray()['config']['sansSerifFont']));
        }
        $this->backupVariablesScss();
        try {
            $this->compileSass($this->user_id);
            $this->syncMixManifestCache();
        } finally {
            $this->restoreVariablesScss();
        }
    }

    private function syncMixManifestCache(): void
    {
        $manifestPath = public_path('mix-manifest.json');
        if (!is_readable($manifestPath)) {
            Cache::forget('mix-manifest');

            return;
        }

        $manifest = json_decode(file_get_contents($manifestPath), true);
        if ($manifest === null) {
            Cache::forget('mix-manifest');

            return;
        }

        Cache::forget('mix-manifest');
        Cache::put('mix-manifest', $manifest, now()->addHours(24));
    }

    /**
     * Write variables in file
     *
     * @param $data
     */
    private function writeColors($data)
    {
        $tenant = app('currentTenant');
        $tenantId = $tenant ? $tenant->id : null;

        // Now generate the _colors.scss file
        $contents = "// Changed theme colors\n";
        foreach ($data as $key => $value) {
            $contents .= $value['id'] . ': ' . $value['value'] . ";\n";
        }
        if ($tenantId) {
            // Create tenant-specific colors file
            $tenantSassPath = app()->resourcePath('sass/tenant_' . $tenantId);

            if (!file_exists($tenantSassPath)) {
                mkdir($tenantSassPath, 0755, true);
            }

            File::put(app()->resourcePath('sass/tenant_' . $tenantId) . '/_colors.scss', $contents);
        } else {
            File::put(app()->resourcePath('sass') . '/_colors.scss', $contents);
        }
    }

    /**
     * Write variables font in file
     *
     * @param $sansSerif
     */
    private function writeFonts($sansSerif)
    {
        $tenant = app('currentTenant');
        $tenantId = $tenant ? $tenant->id : null;

        $sansSerif = $sansSerif ? $sansSerif : $this->sansSerifFontDefault();
        // Generate the _fonts.scss file
        $contents = "// Changed theme fonts\n";
        $contents .= '$font-family-sans-serif: ' . $sansSerif->id . " !default;\n";

        if ($tenantId) {
            // Create tenant-specific fonts file
            $tenantSassPath = app()->resourcePath('sass/tenant_' . $tenantId);

            if (!file_exists($tenantSassPath)) {
                mkdir($tenantSassPath, 0755, true);
            }

            File::put($tenantSassPath . '/_fonts.scss', $contents);
        } else {
            File::put(app()->resourcePath('sass') . '/_fonts.scss', $contents);
        }
    }

    private function backupVariablesScss()
    {
        $variablesScss = File::get(app()->resourcePath('sass/_variables.scss'));
        File::put(app()->resourcePath('sass/_variables.scss.backup'), $variablesScss);
    }

    private function restoreVariablesScss()
    {
        $variablesScss = File::get(app()->resourcePath('sass/_variables.scss.backup'));
        File::put(app()->resourcePath('sass/_variables.scss'), $variablesScss);
        File::delete(app()->resourcePath('sass/_variables.scss.backup'));
    }

    /**
     * run jobs compile
     */
    private function compileSass($userId)
    {
        $tenant = app('currentTenant');
        $tenantId = $tenant ? $tenant->id : null;

        if ($tenantId) {
            $variablesScss = File::get(app()->resourcePath('sass/_variables.scss'));
            foreach (['fonts', 'colors'] as $file) {
                if (File::exists(app()->resourcePath('sass/tenant_' . $tenantId . '/_' . $file . '.scss'))) {
                    $modifiedVariablesScss = str_replace('@import \'' . $file . '\';', '@import \'tenant_' . $tenantId . '/' . $file . '\';', $variablesScss);
                    if ($modifiedVariablesScss === $variablesScss) {
                        throw new CompileSassException('Could not find parts to modify. Did the _variables.scss file get corrupted?');
                    }
                    $variablesScss = $modifiedVariablesScss;
                }
            }
            File::put(app()->resourcePath('sass/_variables.scss'), $variablesScss);

            // Compile tenant-specific Sass files
            $this->run(new CompileSass([
                'tag' => 'sidebar',
                'origin' => 'resources/sass/sidebar/sidebar.scss',
                'target' => 'public/css/sidebar_tenant_' . $tenantId . '.css',
                'user' => $userId,
            ]));
            $this->updateTenantMixManifest($tenantId, 'sidebar');

            $this->run(new CompileSass([
                'tag' => 'app',
                'origin' => 'resources/sass/app.scss',
                'target' => 'public/css/app_tenant_' . $tenantId . '.css',
                'user' => $userId,
            ]));
            $this->updateTenantMixManifest($tenantId, 'app');

            $this->run(new CompileSass([
                'tag' => 'queues',
                'origin' => 'resources/sass/admin/queues.scss',
                'target' => 'public/css/admin/queues.css',
                'user' => $userId,
            ]));
        } else {
            $this->run(new CompileSass([
                'tag' => 'sidebar',
                'origin' => 'resources/sass/sidebar/sidebar.scss',
                'target' => 'public/css/sidebar.css',
                'user' => $userId,
            ]));
            $this->run(new CompileSass([
                'tag' => 'app',
                'origin' => 'resources/sass/app.scss',
                'target' => 'public/css/app.css',
                'user' => $userId,
            ]));
            $this->run(new CompileSass([
                'tag' => 'queues',
                'origin' => 'resources/sass/admin/queues.scss',
                'target' => 'public/css/admin/queues.css',
                'user' => $userId,
            ]));
        }
    }

    /**
     * Default Sans Serif Font
     *
     * @return \stdClass
     */
    private function sansSerifFontDefault()
    {
        $data = new \stdClass();
        $data->id = "'Open Sans'";
        $data->title = "'Open Sans'";

        return $data;
    }

    /**
     * Update tenant mix manifest
     *
     * @param $tenantId
     */
    private function updateTenantMixManifest($tenantId, $tag)
    {
        $manifestFile = public_path('mix-manifest.json');
        if (!file_exists($manifestFile)) {
            return;
        }

        $manifest = json_decode(file_get_contents($manifestFile), true);
        if ($manifest === null) {
            return;
        }

        // Hashed manifest value (CDN-safe); compile writes the stable key path first.
        $guid = bin2hex(random_bytes(16));
        $tenantAppKey = "/css/{$tag}_tenant_{$tenantId}.css";
        $tenantAppValue = "/css/{$tag}_tenant_{$tenantId}.{$guid}.css";

        $priorPath = is_string($manifest[$tenantAppKey] ?? null)
            ? strtok($manifest[$tenantAppKey], '?')
            : '';
        if (
            $priorPath !== ''
            && !in_array($priorPath, [$tenantAppKey, $tenantAppValue], true)
            && File::exists($priorFile = public_path($priorPath))
        ) {
            File::delete($priorFile);
        }
        if (File::exists($stable = public_path($tenantAppKey))) {
            File::move($stable, public_path($tenantAppValue));
        }

        $manifest[$tenantAppKey] = $tenantAppValue;

        $encodedManifest = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        file_put_contents($manifestFile, $encodedManifest);
    }

    private function run(CompileSass $compileSass)
    {
        try {
            return $compileSass->handle();
        } catch (CompileSassException $e) {
            throw new HttpException(500, $e->getMessage(), $e);
        }
    }
}

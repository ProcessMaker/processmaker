<?php

namespace ProcessMaker\Providers;

use Illuminate\Foundation\Mix;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class MixServiceProvider extends ServiceProvider
{
    /**
     * Register services.
     */
    public function register(): void
    {
        $this->app->singleton(Mix::class, function ($app) {
            return new class extends Mix {
                /**
                 * Get the path to a versioned Mix file.
                 *
                 * @param  string  $path
                 * @param  string  $manifestDirectory
                 * @return HtmlString|string
                 *
                 * @throws \Exception
                 */
                public function __invoke($path, $manifestDirectory = '')
                {
                    $tenant = app()->bound('currentTenant') ? app('currentTenant') : null;

                    if (!$tenant) {
                        return parent::__invoke($path, $manifestDirectory);
                    }

                    $manifestPath = public_path('mix-manifest.json');
                    $manifest = null;
                    if (is_readable($manifestPath)) {
                        $manifest = json_decode(file_get_contents($manifestPath), true);
                    }
                    if ($manifest === null) {
                        $manifest = Cache::get('mix-manifest');
                    }
                    if ($manifest === null) {
                        return parent::__invoke($path, $manifestDirectory);
                    }

                    $pathInfo = pathinfo($path);
                    $tenantPath = $pathInfo['dirname'] . '/' . $pathInfo['filename'] . '_tenant_' . $tenant->id;

                    $matchingKeys = array_values(array_filter(
                        array_keys($manifest),
                        fn ($key) => Str::contains($key, $tenantPath)
                    ));

                    if (count($matchingKeys) === 1) {
                        $path = $matchingKeys[0];
                    }

                    // Laravel Mix caches mix-manifest.json per worker; read manifest above avoids stale hashed CSS URLs on Octane.
                    return $this->versionedAssetFromManifest($path, $manifestDirectory, $manifest);
                }

                /**
                 * @param  array<string, string>  $manifest
                 * @return HtmlString|string
                 */
                private function versionedAssetFromManifest($path, $manifestDirectory, array $manifest)
                {
                    if (!str_starts_with($path, '/')) {
                        $path = "/{$path}";
                    }

                    if ($manifestDirectory && !str_starts_with($manifestDirectory, '/')) {
                        $manifestDirectory = "/{$manifestDirectory}";
                    }

                    if (!isset($manifest[$path])) {
                        return parent::__invoke($path, $manifestDirectory);
                    }

                    return new HtmlString(app('config')->get('app.mix_url') . $manifestDirectory . $manifest[$path]);
                }
            };
        });
    }

    /**
     * Bootstrap services.
     */
    public function boot(): void
    {
        //
    }
}

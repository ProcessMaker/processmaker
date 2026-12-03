<?php

namespace ProcessMaker;

use Illuminate\Foundation\Mix;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

class TenantAwareMix extends Mix
{
    /**
     * @param  string  $path
     * @param  string  $manifestDirectory
     * @return HtmlString|string
     */
    public function __invoke($path, $manifestDirectory = '')
    {
        $tenant = $this->currentTenant();
        if ($tenant === null) {
            return parent::__invoke($path, $manifestDirectory);
        }

        // Customize UI only versiones entries in public/mix-manifest.json (not package manifests).
        if ($manifestDirectory !== '') {
            return parent::__invoke($path, $manifestDirectory);
        }

        $manifest = $this->loadMixManifest();
        if ($manifest === null) {
            return parent::__invoke($path, $manifestDirectory);
        }

        $path = $this->resolveTenantManifestKey($path, $tenant, $manifest);

        return $this->versionedAssetFromManifest($path, $manifestDirectory, $manifest);
    }

    private function currentTenant(): ?object
    {
        return app()->bound('currentTenant') ? app('currentTenant') : null;
    }

    /**
     * @return array<string, string>|null
     */
    private function loadMixManifest(): ?array
    {
        $manifestPath = public_path('mix-manifest.json');
        $manifest = null;
        if (is_readable($manifestPath)) {
            $manifest = json_decode(file_get_contents($manifestPath), true);
        }

        if ($manifest !== null) {
            return $manifest;
        }

        return Cache::get('mix-manifest');
    }

    /**
     * @param  array<string, string>  $manifest
     */
    private function resolveTenantManifestKey(string $path, object $tenant, array $manifest): string
    {
        $pathInfo = pathinfo($path);
        $tenantPath = $pathInfo['dirname'] . '/' . $pathInfo['filename'] . '_tenant_' . $tenant->id;

        $matchingKeys = array_values(array_filter(
            array_keys($manifest),
            fn ($key) => Str::contains($key, $tenantPath)
        ));

        if (count($matchingKeys) === 1) {
            return $matchingKeys[0];
        }

        return $path;
    }

    /**
     * Laravel Mix caches mix-manifest.json per worker; resolving from disk avoids stale hashed CSS URLs on Octane.
     *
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
}

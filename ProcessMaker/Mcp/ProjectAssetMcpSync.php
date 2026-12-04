<?php

declare(strict_types=1);

namespace ProcessMaker\Mcp;

use Illuminate\Database\Eloquent\Model;

final class ProjectAssetMcpSync
{
    public static function syncIfRequested(Model $model, array $input, string $assetModelClass): void
    {
        $projects = $input['projects'] ?? null;

        if (
            hasPackage('package-projects')
            && is_string($projects)
            && $projects !== ''
            && method_exists($model, 'syncProjectAsset')
        ) {
            $model->syncProjectAsset($projects, $assetModelClass);
        }
    }
}

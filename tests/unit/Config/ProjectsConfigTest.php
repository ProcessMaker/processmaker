<?php

declare(strict_types=1);

namespace Tests\Unit\Config;

use Tests\TestCase;

class ProjectsConfigTest extends TestCase
{
    protected function tearDown(): void
    {
        $this->unsetLazyProjectAssetsCacheEnvironmentVariable();

        parent::tearDown();
    }

    public function testLazyProjectAssetsCacheDefaultsToFalse(): void
    {
        $this->unsetLazyProjectAssetsCacheEnvironmentVariable();

        $configuration = include base_path('config/projects.php'); // NOSONAR: load fresh config after changing environment variables.

        $this->assertArrayHasKey('lazy_project_assets_cache_on_model_save', $configuration);
        $this->assertFalse($configuration['lazy_project_assets_cache_on_model_save']);
    }

    public function testLazyProjectAssetsCacheCanBeEnabledViaEnv(): void
    {
        putenv('PROJECT_LAZY_PROJECT_ASSETS_CACHE=true');
        $_ENV['PROJECT_LAZY_PROJECT_ASSETS_CACHE'] = 'true';

        $configuration = include base_path('config/projects.php'); // NOSONAR: load fresh config after changing environment variables.

        $this->assertTrue($configuration['lazy_project_assets_cache_on_model_save']);
    }

    private function unsetLazyProjectAssetsCacheEnvironmentVariable(): void
    {
        putenv('PROJECT_LAZY_PROJECT_ASSETS_CACHE');
        unset($_ENV['PROJECT_LAZY_PROJECT_ASSETS_CACHE'], $_SERVER['PROJECT_LAZY_PROJECT_ASSETS_CACHE']);
    }
}

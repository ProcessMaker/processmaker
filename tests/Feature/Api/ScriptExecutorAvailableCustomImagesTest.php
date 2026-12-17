<?php

namespace Tests\Feature\Api;

use Mockery;
use ProcessMaker\Models\ScriptExecutor;
use ProcessMaker\Models\User;
use ProcessMaker\Services\ScriptMicroserviceService;
use Tests\Feature\Shared\RequestHelper;
use Tests\TestCase;

class ScriptExecutorAvailableCustomImagesTest extends TestCase
{
    use RequestHelper;

    private const URL = '/script-executors/available-custom-images/php';

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create(['is_administrator' => true]);
    }

    public function testReturnsInitDockerfileForEachImageTag(): void
    {
        $service = Mockery::mock(ScriptMicroserviceService::class);
        $service->shouldReceive('getCustomImages')->with('php')->once()->andReturn([
            ['image' => 'registry.test/processmaker/executor-php:v2026.12.2', 'dockerfile' => null],
            ['image' => 'registry.test/processmaker/executor-php:v2026.12.2-8.3', 'dockerfile' => "FROM php:8.3-cli-alpine\n"],
            ['image' => 'registry.test/processmaker/executor-php:v2026.12.2-8.5', 'dockerfile' => "FROM php:8.5-cli-alpine\n"],
        ]);
        $this->app->instance(ScriptMicroserviceService::class, $service);

        $response = $this->apiCall('GET', self::URL);

        $response->assertStatus(200);
        $images = collect($response->json('images'))->keyBy('value');

        $this->assertSame(['v2026.12.2', 'v2026.12.2-8.3', 'v2026.12.2-8.5'], $images->keys()->all());
        $this->assertSame('executor-php:v2026.12.2-8.3', $images['v2026.12.2-8.3']['text']);
        $this->assertSame(ScriptExecutor::initDockerfile('php'), $images['v2026.12.2']['initDockerFile']);
        $this->assertStringStartsWith('FROM php:8.3-cli-alpine', $images['v2026.12.2-8.3']['initDockerFile']);
        $this->assertStringStartsWith('FROM php:8.5-cli-alpine', $images['v2026.12.2-8.5']['initDockerFile']);
    }
}

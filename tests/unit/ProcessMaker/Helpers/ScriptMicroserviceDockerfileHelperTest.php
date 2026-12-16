<?php

namespace Tests\Unit\ProcessMaker\Helpers;

use ProcessMaker\Helpers\ScriptMicroserviceDockerfileHelper;
use ProcessMaker\Models\ScriptExecutor;
use Tests\TestCase;

class ScriptMicroserviceDockerfileHelperTest extends TestCase
{
    public function testTagWithRuntimeVersionResolvesTheLanguageTemplate(): void
    {
        foreach (['8.3', '8.4', '8.5'] as $phpVersion) {
            $dockerfile = ScriptMicroserviceDockerfileHelper::get('php', 'v2026.12.2-' . $phpVersion);

            $this->assertStringStartsWith("FROM php:{$phpVersion}-cli-alpine\n", $dockerfile);
            $this->assertStringNotContainsString('8.x', $dockerfile);
        }
    }

    public function testOnlyThePlaceholderChangesBetweenRuntimeVersions(): void
    {
        $template = file_get_contents(resource_path('script-microservice/dockerfiles/php.Dockerfile'));

        $this->assertSame(
            str_replace('8.x', '8.4', $template),
            ScriptMicroserviceDockerfileHelper::get('php', 'v2026.12.2-8.4')
        );
    }

    public function testTagWithoutRuntimeVersionUsesTheDefaultExecutorDockerfile(): void
    {
        $this->assertSame(
            ScriptExecutor::initDockerfile('php'),
            ScriptMicroserviceDockerfileHelper::get('php', 'v2026.12.2')
        );
    }

    public function testNullOrNonNumericSuffixUsesTheDefaultExecutorDockerfile(): void
    {
        $default = ScriptExecutor::initDockerfile('php');

        $this->assertSame($default, ScriptMicroserviceDockerfileHelper::get('php', null));
        $this->assertSame($default, ScriptMicroserviceDockerfileHelper::get('php', 'v2026.12.2-beta'));
        $this->assertSame($default, ScriptMicroserviceDockerfileHelper::get('php', 'v2026.12.2-8.4;rm'));
    }

    public function testTagWithRuntimeVersionForLanguageWithoutTemplateReturnsEmptyString(): void
    {
        $this->assertSame('', ScriptMicroserviceDockerfileHelper::get('javascript', 'v2026.12.2-22'));
    }
}

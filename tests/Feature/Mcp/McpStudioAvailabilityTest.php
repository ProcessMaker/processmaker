<?php

declare(strict_types=1);

namespace Tests\Feature\Mcp;

use ProcessMaker\Mcp\McpStudioAvailability;
use Tests\TestCase;

class McpStudioAvailabilityTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'mcp-studio.enabled' => false,
            'mcp-studio.pm3_to_pm4_migration_enabled' => false,
        ]);
    }

    public function testDisabledWhenStudioFlagIsOff(): void
    {
        config(['mcp-studio.enabled' => false]);

        $this->assertFalse(McpStudioAvailability::isEnabled());
        $this->assertFalse(McpStudioAvailability::isAvailable());
        $this->assertFalse(McpStudioAvailability::isMigrationEnabled());
    }

    public function testMigrationRequiresBothFlags(): void
    {
        config([
            'mcp-studio.enabled' => true,
            'mcp-studio.pm3_to_pm4_migration_enabled' => false,
        ]);
        $this->assertFalse(McpStudioAvailability::isMigrationEnabled());

        config(['mcp-studio.pm3_to_pm4_migration_enabled' => true]);
        $this->assertTrue(McpStudioAvailability::isMigrationEnabled());
    }

    public function testMigrationAloneDoesNothingWithoutStudio(): void
    {
        config([
            'mcp-studio.enabled' => false,
            'mcp-studio.pm3_to_pm4_migration_enabled' => true,
        ]);

        $this->assertFalse(McpStudioAvailability::isMigrationEnabled());
    }

    public function testIsAvailableWhenPluginDirectoryExists(): void
    {
        config(['mcp-studio.enabled' => true]);

        if (!is_dir(storage_path('plugins/mcp-studio'))) {
            $this->markTestSkipped('mcp-studio plugin directory not present in this environment');
        }

        $this->assertTrue(McpStudioAvailability::isAvailable());
    }
}
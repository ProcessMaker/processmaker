<?php

declare(strict_types=1);

namespace ProcessMaker\Mcp;

use ProcessMaker\Managers\PluginManager;

/**
 * PM Studio MCP availability for Designer AI Studio UI and related prompts.
 *
 * Controlled by PM_STUDIO_MCP_ENABLED (no license). When enabled, the mcp-studio plugin or
 * Composer package must still be present.
 */
final class McpStudioAvailability
{
    public const PLUGIN_DIRECTORY = 'mcp-studio';

    private const MCP_STUDIO_PACKAGE_PROVIDER = 'ProcessMaker\Package\McpStudio\PackageServiceProvider';

    public static function isEnabled(): bool
    {
        return filter_var(config('mcp-studio.enabled', false), FILTER_VALIDATE_BOOLEAN);
    }

    public static function isMigrationEnabled(): bool
    {
        return self::isEnabled()
            && filter_var(config('mcp-studio.pm3_to_pm4_migration_enabled', false), FILTER_VALIDATE_BOOLEAN);
    }

    public static function isAvailable(): bool
    {
        return self::isEnabled()
            && (app()->providerIsLoaded(self::MCP_STUDIO_PACKAGE_PROVIDER) || self::isPluginInstalled());
    }

    private static function isPluginInstalled(): bool
    {
        if (class_exists(PluginManager::class)) {
            foreach (app(PluginManager::class)->list() as $plugin) {
                if (($plugin['name'] ?? '') === self::PLUGIN_DIRECTORY
                    && ($plugin['enabled'] ?? '') === 'Enabled') {
                    return true;
                }
            }
        }

        return is_dir(storage_path('plugins/' . self::PLUGIN_DIRECTORY));
    }
}
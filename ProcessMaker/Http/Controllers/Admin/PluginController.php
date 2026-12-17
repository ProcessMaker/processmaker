<?php

namespace ProcessMaker\Http\Controllers\Admin;

use Illuminate\Http\Request;
use ProcessMaker\Http\Controllers\Controller;

class PluginController extends Controller
{
    public function index(Request $request)
    {
        // PM Studio MCP has no license: PM_STUDIO_MCP_ENABLED and PM3_TO_PM4_MIGRATION_ENABLED (the package's own
        // config) decide whether the MCP setup prompt and its PM3 migration project type are offered. The keys are
        // absent when the package is not installed, which reads as disabled.
        $mcpStudioEnabled = filter_var(config('mcp-studio.enabled', false), FILTER_VALIDATE_BOOLEAN);
        $migrationEnabled = $mcpStudioEnabled
            && filter_var(config('mcp-studio.pm3_to_pm4_migration_enabled', false), FILTER_VALIDATE_BOOLEAN);

        return view('admin.plugins.index', compact('mcpStudioEnabled', 'migrationEnabled'));
    }
}

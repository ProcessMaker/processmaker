<?php

use Database\Seeders\McpSettingsSeeder;
use ProcessMaker\Mcp\McpGuidance;
use ProcessMaker\Models\Setting;
use ProcessMaker\Upgrades\UpgradeMigration as Upgrade;

/**
 * Platform skills are no longer installed with `npx skills add`; the PM Studio MCP plugin serves them through MCP.
 * The seeder only rewrites the helper text of the mcp.skills setting when it runs, and seeders do not run on
 * upgrade, so refresh the stored text here. The skills themselves (admin custom skills) are not touched.
 */
class UpdateMcpSkillsHelper extends Upgrade
{
    /**
     * Run the upgrade migration.
     */
    public function up(): void
    {
        $setting = Setting::where('key', McpGuidance::SKILLS_KEY)->first();
        if ($setting === null || $setting->helper === McpSettingsSeeder::SKILLS_HELPER) {
            return;
        }

        $setting->helper = McpSettingsSeeder::SKILLS_HELPER;
        $setting->saveOrFail();
    }

    /**
     * The previous helper text pointed at a CLI flow that no longer exists, so there is nothing to restore.
     */
    public function down(): void
    {
        //
    }
}

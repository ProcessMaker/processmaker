<?php

namespace Tests\Feature\Upgrade;

use Database\Seeders\McpSettingsSeeder;
use ProcessMaker\Mcp\McpGuidance;
use ProcessMaker\Models\Setting;
use Tests\TestCase;

class UpdateMcpSkillsHelperTest extends TestCase
{
    private function runUpgrade(): void
    {
        require_once base_path('upgrades/2026_11_30_120000_update_mcp_skills_helper.php');
        (new \UpdateMcpSkillsHelper())->up();
    }

    public function testRewritesTheOldHelperAndKeepsTheSkills(): void
    {
        $skills = [['id' => 'custom-1', 'name' => 'Tone', 'slug' => 'tone', 'content' => 'x']];
        Setting::factory()->create([
            'key' => McpGuidance::SKILLS_KEY,
            'format' => 'component',
            'config' => $skills,
            'name' => 'Skills',
            'helper' => 'Platform skills are installed from the Skills repository (npx skills add processmaker/skills).',
            'group' => 'MCP',
            'ui' => ['component' => 'McpSkills'],
        ]);

        $this->runUpgrade();

        $setting = Setting::where('key', McpGuidance::SKILLS_KEY)->first();
        $this->assertSame(McpSettingsSeeder::SKILLS_HELPER, $setting->helper);
        $this->assertStringNotContainsString('npx skills', $setting->helper);
        $this->assertStringContainsString('mcp-studio', $setting->helper);
        $this->assertSame($skills, $setting->config);
    }

    public function testDoesNothingWhenTheSettingDoesNotExistOrIsCurrent(): void
    {
        $this->runUpgrade();
        $this->assertNull(Setting::where('key', McpGuidance::SKILLS_KEY)->first());

        Setting::factory()->create([
            'key' => McpGuidance::SKILLS_KEY,
            'format' => 'component',
            'config' => [],
            'name' => 'Skills',
            'helper' => McpSettingsSeeder::SKILLS_HELPER,
            'group' => 'MCP',
            'ui' => ['component' => 'McpSkills'],
        ]);
        $updatedAt = Setting::where('key', McpGuidance::SKILLS_KEY)->first()->updated_at;

        $this->runUpgrade();

        $this->assertEquals($updatedAt, Setting::where('key', McpGuidance::SKILLS_KEY)->first()->updated_at);
    }
}

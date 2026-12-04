<?php

namespace Tests\Feature\Mcp;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use ProcessMaker\Mcp\Processes\ProcessCatalog;
use ProcessMaker\Mcp\Screens\ScreenCatalog;
use ProcessMaker\Models\Process;
use ProcessMaker\Models\Screen;
use ProcessMaker\Models\ScreenCategory;
use ProcessMaker\Package\Projects\Models\Project;
use Tests\Feature\Shared\RequestHelper;
use Tests\TestCase;

class ProjectMcpProjectsTest extends TestCase
{
    use RequestHelper;

    private function actAsAdminWithProjectsPackage(): void
    {
        if (!hasPackage('package-projects')) {
            $this->markTestSkipped('package-projects is not installed.');
        }

        $this->actingAs($this->user);
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function minimalScreenInput(array $extra = []): array
    {
        $category = ScreenCategory::factory()->create();

        return array_merge([
            'title' => 'MCP Project Screen ' . uniqid(),
            'description' => 'Project linkage test',
            'type' => 'FORM',
            'screen_category_id' => $category->id,
            'config' => [
                ['name' => 'Page', 'items' => []],
            ],
        ], $extra);
    }

    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function minimalProcessInput(array $extra = []): array
    {
        return array_merge([
            'name' => 'MCP Project Process ' . uniqid(),
            'description' => 'Project linkage test',
        ], $extra);
    }

    private function pivotCount(int $assetId, string $assetType): int
    {
        return DB::table('project_assets')
            ->where('asset_id', $assetId)
            ->where('asset_type', $assetType)
            ->count();
    }

    public function testCreateScreenWithoutProjectsLeavesNoProjectAssetPivot(): void
    {
        $this->actAsAdminWithProjectsPackage();

        $catalog = app(ScreenCatalog::class);
        $result = $catalog->create($this->user, $this->minimalScreenInput());
        $screenId = (int) $result['id'];

        $this->assertSame(0, $this->pivotCount($screenId, Screen::class));
    }

    public function testCreateScreenWithProjectsLinksPivot(): void
    {
        $this->actAsAdminWithProjectsPackage();

        $project = Project::factory()->create();
        $catalog = app(ScreenCatalog::class);
        $result = $catalog->create($this->user, $this->minimalScreenInput([
            'projects' => (string) $project->id,
        ]));
        $screenId = (int) $result['id'];

        $this->assertSame(1, $this->pivotCount($screenId, Screen::class));
        $this->assertDatabaseHas('project_assets', [
            'project_id' => $project->id,
            'asset_id' => $screenId,
            'asset_type' => Screen::class,
        ]);
    }

    public function testUpdateScreenWithoutProjectsKeepsExistingMembership(): void
    {
        $this->actAsAdminWithProjectsPackage();

        $project = Project::factory()->create();
        $catalog = app(ScreenCatalog::class);
        $result = $catalog->create($this->user, $this->minimalScreenInput());
        $screen = Screen::query()->findOrFail((int) $result['id']);
        $screen->syncProjectAsset(
            Request::create('/', 'POST', ['projects' => (string) $project->id]),
            Screen::class,
        );

        $catalog->update($this->user, [
            'id' => $screen->id,
            'description' => 'Updated without projects param',
        ]);

        $this->assertSame(1, $this->pivotCount($screen->id, Screen::class));
        $this->assertDatabaseHas('project_assets', [
            'project_id' => $project->id,
            'asset_id' => $screen->id,
            'asset_type' => Screen::class,
        ]);
    }

    public function testCreateProcessWithoutProjectsLeavesNoProjectAssetPivot(): void
    {
        $this->actAsAdminWithProjectsPackage();

        $catalog = app(ProcessCatalog::class);
        $result = $catalog->create($this->user, $this->minimalProcessInput());
        $processId = (int) $result['id'];

        $this->assertSame(0, $this->pivotCount($processId, Process::class));
    }

    public function testCreateProcessWithProjectsLinksPivot(): void
    {
        $this->actAsAdminWithProjectsPackage();

        $project = Project::factory()->create();
        $catalog = app(ProcessCatalog::class);
        $result = $catalog->create($this->user, $this->minimalProcessInput([
            'projects' => (string) $project->id,
        ]));
        $processId = (int) $result['id'];

        $this->assertSame(1, $this->pivotCount($processId, Process::class));
        $this->assertDatabaseHas('project_assets', [
            'project_id' => $project->id,
            'asset_id' => $processId,
            'asset_type' => Process::class,
        ]);
    }

    public function testUpdateProcessWithoutProjectsKeepsExistingMembership(): void
    {
        $this->actAsAdminWithProjectsPackage();

        $project = Project::factory()->create();
        $catalog = app(ProcessCatalog::class);
        $result = $catalog->create($this->user, $this->minimalProcessInput());
        $process = Process::query()->findOrFail((int) $result['id']);
        $process->syncProjectAsset(
            Request::create('/', 'POST', ['projects' => (string) $project->id]),
            Process::class,
        );

        $catalog->update($this->user, [
            'id' => $process->id,
            'description' => 'Updated without projects param',
        ]);

        $this->assertSame(1, $this->pivotCount($process->id, Process::class));
        $this->assertDatabaseHas('project_assets', [
            'project_id' => $project->id,
            'asset_id' => $process->id,
            'asset_type' => Process::class,
        ]);
    }
}
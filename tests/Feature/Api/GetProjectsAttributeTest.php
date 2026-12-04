<?php

namespace Tests\Feature\Api;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use ProcessMaker\Models\Process;
use ProcessMaker\Package\Projects\Models\Project;
use Tests\Feature\Shared\RequestHelper;
use Tests\TestCase;

class GetProjectsAttributeTest extends TestCase
{
    use RequestHelper;

    private function captureQueries(callable $callback): array
    {
        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = $query->sql;
        });

        $callback();

        return $queries;
    }

    private function projectRelatedQueries(array $queries): array
    {
        return array_values(array_filter($queries, function (string $sql): bool {
            return str_contains($sql, 'project_assets') || str_contains($sql, '`projects`');
        }));
    }

    public function testGetProjectsAttributeEagerLoadsProjectsWithoutNPlusOne(): void
    {
        if (!hasPackage('package-projects')) {
            $this->markTestSkipped('package-projects is not installed.');
        }

        $process = Process::factory()->create();
        $projects = Project::factory()->count(3)->create();
        $projectIds = $projects->pluck('id')->implode(',');

        $process->syncProjectAsset(
            Request::create('/', 'POST', ['projects' => $projectIds]),
            Process::class,
        );

        $process->refresh();

        $queries = $this->captureQueries(function () use ($process, $projects): void {
            $json = $process->projects;
            $decoded = json_decode($json, true);
            $this->assertIsArray($decoded);
            $this->assertCount(3, $decoded);
            $this->assertEqualsCanonicalizing(
                $projects->pluck('id')->all(),
                collect($decoded)->pluck('id')->all(),
            );
        });

        $projectQueries = $this->projectRelatedQueries($queries);
        $this->assertLessThanOrEqual(
            2,
            count($projectQueries),
            'Expected at most two queries (pivot + eager projects), got: ' . implode('; ', $projectQueries),
        );
    }

    public function testGetProjectsAttributeReturnsEmptyJsonWhenAssetHasNoId(): void
    {
        if (!hasPackage('package-projects')) {
            $this->markTestSkipped('package-projects is not installed.');
        }

        $process = new Process();
        $this->assertSame('[]', $process->projects);
    }

    public function testHydratedProjectsStringSkipsDatabaseLookup(): void
    {
        if (!hasPackage('package-projects')) {
            $this->markTestSkipped('package-projects is not installed.');
        }

        $process = Process::factory()->create();
        $payload = json_encode([['id' => 99, 'title' => 'Cached']]);
        $process->setRawAttributes(array_merge($process->getAttributes(), ['projects' => $payload]), true);

        $queries = $this->captureQueries(function () use ($process, $payload): void {
            $this->assertSame($payload, $process->projects);
        });

        $this->assertSame([], $this->projectRelatedQueries($queries));
    }
}
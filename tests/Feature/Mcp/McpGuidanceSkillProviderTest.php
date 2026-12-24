<?php

namespace Tests\Feature\Mcp;

use Illuminate\Container\Container;
use Illuminate\Support\Facades\Log;
use ProcessMaker\Mcp\Contracts\SkillProvider;
use ProcessMaker\Mcp\McpGuidance;
use ProcessMaker\Models\Setting;
use ReflectionProperty;
use RuntimeException;
use Tests\Feature\Shared\RequestHelper;
use Tests\TestCase;

class McpGuidanceSkillProviderTest extends TestCase
{
    use RequestHelper;

    protected function setUp(): void
    {
        parent::setUp();
        $this->forgetInstalledSkillProviders();
    }

    /**
     * Installed packages tag their own providers on boot; each test starts with only the ones it registers.
     */
    private function forgetInstalledSkillProviders(): void
    {
        $property = new ReflectionProperty(Container::class, 'tags');
        $tags = $property->getValue($this->app);
        unset($tags[McpGuidance::PROVIDER_TAG]);
        $property->setValue($this->app, $tags);
    }

    private function provider(array $entries): SkillProvider
    {
        return new class($entries) implements SkillProvider {
            public function __construct(private array $entries)
            {
            }

            public function catalog(): array
            {
                return $this->entries;
            }
        };
    }

    private function register(SkillProvider ...$providers): void
    {
        $abstracts = [];
        foreach ($providers as $index => $provider) {
            $abstract = 'test.skill-provider.' . $index;
            $this->app->instance($abstract, $provider);
            $abstracts[] = $abstract;
        }
        $this->app->tag($abstracts, McpGuidance::PROVIDER_TAG);
    }

    private function entry(string $slug, string $source = 'mcp-studio', string $when = 'When it applies'): array
    {
        return [
            'name' => ucfirst($slug),
            'slug' => $slug,
            'when' => $when,
            'uri' => 'pm://mcp-studio/skills/' . $slug,
            'source' => $source,
        ];
    }

    private function seedTenantSkill(string $slug = 'screen-styles'): void
    {
        Setting::factory()->create([
            'key' => McpGuidance::SKILLS_KEY,
            'format' => 'component',
            'config' => [[
                'id' => 'skill-1',
                'name' => 'Screen Styles',
                'slug' => $slug,
                'when' => 'Before create-screen',
                'content' => 'Prefer primary buttons',
            ]],
            'name' => 'Skills',
            'group' => 'MCP',
            'ui' => ['component' => 'McpSkills'],
        ]);
    }

    public function testWithoutProvidersOnlyTenantSkillsAreListed(): void
    {
        $this->seedTenantSkill();
        $guidance = app(McpGuidance::class);

        $this->assertSame([], $guidance->providerSkills());
        $this->assertSame(['screen-styles'], array_column($guidance->payload()['skills'], 'slug'));
        $this->assertStringNotContainsString('Platform skills', $guidance->instructionsAppendix());
    }

    public function testProviderSkillsAreListedAfterTenantSkillsWithTheirSource(): void
    {
        $this->seedTenantSkill();
        $this->register($this->provider([$this->entry('pm4-process'), $this->entry('pm4-screen')]));
        $guidance = app(McpGuidance::class);

        $skills = $guidance->payload()['skills'];

        $this->assertSame(['screen-styles', 'pm4-process', 'pm4-screen'], array_column($skills, 'slug'));
        $this->assertSame('pm://mcp/skills/screen-styles', $skills[0]['uri']);
        $this->assertArrayNotHasKey('source', $skills[0]);
        $this->assertSame('mcp-studio', $skills[1]['source']);
        $this->assertSame('pm://mcp-studio/skills/pm4-process', $skills[1]['uri']);
        $this->assertSame('pm4-process', $skills[1]['id']);
        $this->assertArrayNotHasKey('content', $skills[1]);
    }

    public function testInstructionsGetOneLineAboutPlatformSkillsNotTheWholeCatalog(): void
    {
        $this->register($this->provider([$this->entry('pm4-process'), $this->entry('pm4-screen')]));

        $appendix = app(McpGuidance::class)->instructionsAppendix();

        $this->assertStringContainsString('## Platform skills', $appendix);
        $this->assertStringContainsString('2 ProcessMaker platform skills', $appendix);
        $this->assertStringContainsString('get-skill-install-plan', $appendix);
        $this->assertStringNotContainsString('pm4-process', $appendix);
    }

    public function testFirstProviderKeepsADuplicateSlugAndTheClashIsLogged(): void
    {
        Log::spy();
        $this->register(
            $this->provider([$this->entry('pm4-process', 'first')]),
            $this->provider([$this->entry('pm4-process', 'second'), $this->entry('pm4-screen', 'second')]),
        );

        $skills = app(McpGuidance::class)->providerSkills();

        $this->assertSame(['pm4-process', 'pm4-screen'], array_column($skills, 'slug'));
        $this->assertSame(['first', 'second'], array_column($skills, 'source'));
        Log::shouldHaveReceived('warning')->withArgs(
            fn ($message, $context = []) => str_contains($message, 'already provided') && $context['slug'] === 'pm4-process'
        )->once();
    }

    public function testTenantSkillWithAProviderSlugIsShadowedAndWarnedOnce(): void
    {
        Log::spy();
        $this->seedTenantSkill('pm4-process');
        $this->register($this->provider([$this->entry('pm4-process')]));
        $guidance = app(McpGuidance::class);

        $this->assertSame([], $guidance->skills());
        $this->assertNull($guidance->skillBySlug('pm4-process'));
        $this->assertSame(['pm4-process'], array_column($guidance->payload()['skills'], 'slug'));
        $this->assertSame('pm://mcp-studio/skills/pm4-process', $guidance->payload()['skills'][0]['uri']);
        Log::shouldHaveReceived('warning')->withArgs(
            fn ($message) => str_contains($message, 'shadowed by a platform skill')
        )->once();
    }

    public function testInvalidEntriesAndBrokenProvidersAreSkippedWithoutBreakingGuidance(): void
    {
        Log::spy();
        $broken = new class implements SkillProvider {
            public function catalog(): array
            {
                throw new RuntimeException('provider is down');
            }
        };
        $this->register(
            $broken,
            $this->provider([
                $this->entry('pm4-ok'),
                'not-an-array',
                ['name' => '', 'slug' => 'empty-name', 'uri' => 'pm://x'],
                ['name' => 'Bad slug', 'slug' => 'Bad Slug', 'uri' => 'pm://x'],
                ['name' => 'Traversal', 'slug' => '../etc', 'uri' => 'pm://x'],
                ['name' => 'No uri', 'slug' => 'no-uri'],
                ['name' => 'Bad when', 'slug' => 'bad-when', 'uri' => 'pm://x', 'when' => ['x']],
            ]),
        );

        $skills = app(McpGuidance::class)->providerSkills();

        $this->assertSame(['pm4-ok'], array_column($skills, 'slug'));
        Log::shouldHaveReceived('warning')->withArgs(
            fn ($message) => str_contains($message, 'provider failed')
        )->once();
        Log::shouldHaveReceived('warning')->withArgs(
            fn ($message) => str_contains($message, 'invalid entry')
        )->times(6);
    }

    public function testTaggedServicesThatAreNotProvidersAreIgnored(): void
    {
        $this->app->instance('test.not-a-provider', new \stdClass());
        $this->app->tag(['test.not-a-provider'], McpGuidance::PROVIDER_TAG);

        $this->assertSame([], app(McpGuidance::class)->providerSkills());
    }
}

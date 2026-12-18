<?php

declare(strict_types=1);

namespace ProcessMaker\Mcp;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use ProcessMaker\Mcp\Contracts\SkillProvider;
use ProcessMaker\Models\Setting;
use Throwable;

class McpGuidance
{
    public const SYSTEM_PROMPT_KEY = 'mcp.system_prompt';

    public const SKILLS_KEY = 'mcp.skills';

    public const SKILL_SCOPE_KEY = 'mcp.skills.scope';

    public const SCOPE_SCREENS = 'screens';

    public const SCOPE_PROCESSES = 'processes';

    public const SCOPE_DATA_CONNECTORS = 'data-connectors';

    public const SCOPE_FLOW_GENIES = 'flow-genies';

    /** Container tag of the {@see SkillProvider} implementations that contribute platform skills. */
    public const PROVIDER_TAG = 'mcp.skill-providers';

    private const PROVIDER_SLUG = '/^[a-z0-9]+(?:-[a-z0-9]+)*$/';

    /** @var list<array{id: string, name: string, slug: string, when: string, uri: string, source: string}>|null */
    private ?array $providerSkills = null;

    /** @var array<string, true> */
    private array $warnedShadowed = [];

    public function systemPrompt(): string
    {
        $value = Setting::configByKey(self::SYSTEM_PROMPT_KEY);

        return is_string($value) ? trim($value) : '';
    }

    /**
     * @return list<array{id: string, name: string, slug: string, when: string, content: string, system: bool, scope: string}>
     */
    public function skills(?string $scope = null): array
    {
        $raw = Setting::configByKey(self::SKILLS_KEY);
        if (!is_array($raw)) {
            return [];
        }

        $activeScope = $scope ?? $this->boundScope();
        $skills = [];
        foreach ($raw as $index => $item) {
            if (!is_array($item)) {
                continue;
            }

            $normalized = $this->normalizeSkill($item, $index);
            if ($normalized === null || $this->isShadowedByProvider($normalized['slug'])) {
                continue;
            }

            if (!$this->matchesScope($normalized['scope'], $activeScope)) {
                continue;
            }

            $skills[] = $normalized;
        }

        return $skills;
    }

    /**
     * @return array{id: string, name: string, slug: string, when: string, content: string, system: bool, scope: string}|null
     */
    public function skillBySlug(string $slug): ?array
    {
        $slug = trim($slug);
        if ($slug === '') {
            return null;
        }

        // Lookup ignores server scope so an agent can load a known slug on demand.
        foreach ($this->skillsWithoutScopeFilter() as $skill) {
            if ($skill['slug'] === $slug) {
                return $skill;
            }
        }

        return null;
    }

    public function instructionsAppendix(): string
    {
        $sections = [];

        $prompt = $this->systemPrompt();
        if ($prompt !== '') {
            $sections[] = "## System Prompt\n\n" . $prompt;
        }

        $skills = $this->skills();
        if ($skills !== []) {
            $lines = [
                '## Skills catalog',
                '',
                'Load only skills whose `when` matches the current task.',
                'Call `get-mcp-skill` with the skill slug (or read the Resource URI).',
                'Do not load every skill by default.',
                '',
            ];

            foreach ($skills as $skill) {
                $when = $skill['when'] !== '' ? $skill['when'] : 'Use when relevant to the task';
                $lines[] = "- **{$skill['name']}** — when: {$when} — slug: `{$skill['slug']}` — uri: `pm://mcp/skills/{$skill['slug']}`";
            }

            $sections[] = implode("\n", $lines);
        }

        $providerCount = count($this->providerSkills());
        if ($providerCount > 0) {
            $sections[] = "## Platform skills\n\n"
                . "{$providerCount} ProcessMaker platform skills are provided by other MCP servers "
                . '(see the `source` of each entry in `get-mcp-guidance`). Read a platform skill at its `uri` on '
                . "that server, or install it with that server's `get-skill-install-plan` tool.";
        }

        return implode("\n\n", $sections);
    }

    /**
     * Catalog only — full skill bodies are loaded on demand via get-mcp-skill / resources.
     *
     * Tenant skills first, then the platform skills contributed by registered {@see SkillProvider}s.
     *
     * @return array{system_prompt: string, skills: list<array{id: string, name: string, slug: string, when: string, uri: string, source?: string}>}
     */
    public function payload(): array
    {
        return [
            'system_prompt' => $this->systemPrompt(),
            'skills' => [
                ...array_map(
                    static fn (array $skill): array => [
                        'id' => $skill['id'],
                        'name' => $skill['name'],
                        'slug' => $skill['slug'],
                        'when' => $skill['when'],
                        'uri' => 'pm://mcp/skills/' . $skill['slug'],
                    ],
                    $this->skills(),
                ),
                ...$this->providerSkills(),
            ],
        ];
    }

    /**
     * Platform skills from every registered provider. A provider that fails or returns a malformed entry never
     * breaks guidance; the entry is skipped and logged. Slugs are unique: the first provider to claim one keeps it.
     *
     * @return list<array{id: string, name: string, slug: string, when: string, uri: string, source: string}>
     */
    public function providerSkills(): array
    {
        if ($this->providerSkills !== null) {
            return $this->providerSkills;
        }

        $skills = [];
        $claimed = [];
        foreach (app()->tagged(self::PROVIDER_TAG) as $provider) {
            if (!$provider instanceof SkillProvider) {
                continue;
            }

            try {
                $entries = $provider->catalog();
            } catch (Throwable $exception) {
                Log::warning('MCP skill provider failed.', [
                    'provider' => $provider::class,
                    'exception' => $exception::class,
                ]);

                continue;
            }

            foreach ($entries as $entry) {
                $skill = $this->normalizeProviderSkill($entry);
                if ($skill === null) {
                    Log::warning('MCP skill provider returned an invalid entry.', ['provider' => $provider::class]);

                    continue;
                }
                if (isset($claimed[$skill['slug']])) {
                    Log::warning('MCP skill slug already provided; skipping duplicate.', [
                        'slug' => $skill['slug'],
                        'provider' => $provider::class,
                        'first_provider' => $claimed[$skill['slug']],
                    ]);

                    continue;
                }
                $claimed[$skill['slug']] = $provider::class;
                $skills[] = $skill;
            }
        }

        return $this->providerSkills = $skills;
    }

    /**
     * @return array{id: string, name: string, slug: string, when: string, uri: string, source: string}|null
     */
    private function normalizeProviderSkill(mixed $entry): ?array
    {
        if (!is_array($entry)) {
            return null;
        }

        $name = $entry['name'] ?? null;
        $slug = $entry['slug'] ?? null;
        $uri = $entry['uri'] ?? null;
        $when = $entry['when'] ?? '';
        $source = $entry['source'] ?? '';
        if (
            !is_string($name) || trim($name) === ''
            || !is_string($slug) || preg_match(self::PROVIDER_SLUG, $slug) !== 1
            || !is_string($uri) || trim($uri) === ''
            || !is_string($when) || !is_string($source)
        ) {
            return null;
        }

        return [
            'id' => $slug,
            'name' => trim($name),
            'slug' => $slug,
            'when' => trim($when),
            'uri' => trim($uri),
            'source' => trim($source),
        ];
    }

    /**
     * Platform skills win: a tenant skill that reuses a platform slug is hidden, and a warning says why.
     */
    private function isShadowedByProvider(string $slug): bool
    {
        foreach ($this->providerSkills() as $skill) {
            if ($skill['slug'] === $slug) {
                if (!isset($this->warnedShadowed[$slug])) {
                    $this->warnedShadowed[$slug] = true;
                    Log::warning('Tenant MCP skill is shadowed by a platform skill with the same slug.', [
                        'slug' => $slug,
                    ]);
                }

                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{id: string, name: string, slug: string, when: string, content: string, system: bool, scope: string}>
     */
    private function skillsWithoutScopeFilter(): array
    {
        $raw = Setting::configByKey(self::SKILLS_KEY);
        if (!is_array($raw)) {
            return [];
        }

        $skills = [];
        foreach ($raw as $index => $item) {
            if (!is_array($item)) {
                continue;
            }
            $normalized = $this->normalizeSkill($item, $index);
            if ($normalized !== null && !$this->isShadowedByProvider($normalized['slug'])) {
                $skills[] = $normalized;
            }
        }

        return $skills;
    }

    /**
     * @param array<string, mixed> $item
     * @return array{id: string, name: string, slug: string, when: string, content: string, system: bool, scope: string}|null
     */
    private function normalizeSkill(array $item, int $index): ?array
    {
        $name = trim((string) ($item['name'] ?? ''));
        $content = trim((string) ($item['content'] ?? ''));
        if ($name === '' && $content === '') {
            return null;
        }

        if ($name === '') {
            $name = 'Skill ' . ($index + 1);
        }

        $slug = trim((string) ($item['slug'] ?? ''));
        if ($slug === '') {
            $slug = Str::slug($name);
        }
        if ($slug === '') {
            $slug = 'skill-' . ($index + 1);
        }

        $id = trim((string) ($item['id'] ?? ''));
        if ($id === '') {
            $id = $slug;
        }

        $scope = trim((string) ($item['scope'] ?? ''));

        return [
            'id' => $id,
            'name' => $name,
            'slug' => $slug,
            'when' => trim((string) ($item['when'] ?? '')),
            'content' => $content,
            'system' => !empty($item['system']),
            'scope' => $scope,
        ];
    }

    private function matchesScope(string $skillScope, ?string $activeScope): bool
    {
        if ($activeScope === null || $activeScope === '') {
            return true;
        }

        if ($skillScope === '' || $skillScope === 'all') {
            return true;
        }

        return $skillScope === $activeScope;
    }

    private function boundScope(): ?string
    {
        if (!app()->bound(self::SKILL_SCOPE_KEY)) {
            return null;
        }

        $scope = app(self::SKILL_SCOPE_KEY);

        return is_string($scope) ? $scope : null;
    }
}

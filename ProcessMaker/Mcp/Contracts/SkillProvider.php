<?php

declare(strict_types=1);

namespace ProcessMaker\Mcp\Contracts;

/**
 * A package that ships ProcessMaker skills (for example PM Studio MCP) registers one of these so the skills show
 * up in `get-mcp-guidance` next to the skills admins write in Settings.
 *
 * Only the catalog travels through core: the skill bodies stay on the provider's own MCP server, which the
 * entry's `uri` and `source` point to. Register a provider by tagging it:
 *
 *     $this->app->tag(MySkillProvider::class, McpGuidance::PROVIDER_TAG);
 */
interface SkillProvider
{
    /**
     * @return list<array{name: string, slug: string, when?: string, uri: string, source?: string}>
     *   `slug` is lowercase kebab-case and must be unique across all providers; a duplicate is skipped.
     *   `source` names the MCP server that serves the skill, for example `mcp-studio`.
     */
    public function catalog(): array;
}

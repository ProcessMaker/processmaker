/**
 * Renders the "Coding Agent Setup" prompt with the PM Studio MCP plugin templates
 * (POST /api/1.0/mcp-studio/prompts/render, scenario "setup"), so core shows the same wording
 * as the plugin's Mustache pack.
 *
 * Falls back to the local builder (mcpSetupPrompt.js) when the endpoint is unavailable, for example
 * when the plugin is not installed or is an older version without the render route.
 */
import {
  buildMcpSetupPrompt,
  normalizeMcpProfile,
  resolveWithPlugin,
  stripUrlUserInfo,
} from "../admin/plugins/mcpSetupPrompt";

export const PROMPT_RENDER_PATH = "mcp-studio/prompts/render";

/** Workspace kinds accepted by the endpoint (AgentsTarget enum in mcp-studio). */
export const SETUP_PROMPT_VARIANT = {
  PM4_WITHOUT_PLUGIN: "pm4-without-plugin",
  PM4_WITH_PLUGIN: "pm4-with-plugin",
  MIGRATION_WITHOUT_PLUGIN: "migration-without-plugin",
  MIGRATION_WITH_PLUGIN: "migration-with-plugin",
};

/**
 * Same resolution as SetupPromptViewBuilder::build(): the endpoint rejects a variant that does not
 * match profile + with_plugin.
 * @param {object} options
 * @param {string} [options.profile]
 * @param {boolean} [options.withPlugin]
 * @returns {{ variant: string, withPlugin: boolean }}
 */
export function resolveSetupPromptVariant({ profile = "pm4", withPlugin } = {}) {
  const includePlugin = resolveWithPlugin(withPlugin, profile);
  const isMigration = normalizeMcpProfile(profile) === "migration";

  if (isMigration) {
    return {
      variant: includePlugin
        ? SETUP_PROMPT_VARIANT.MIGRATION_WITH_PLUGIN
        : SETUP_PROMPT_VARIANT.MIGRATION_WITHOUT_PLUGIN,
      withPlugin: includePlugin,
    };
  }

  return {
    variant: includePlugin
      ? SETUP_PROMPT_VARIANT.PM4_WITH_PLUGIN
      : SETUP_PROMPT_VARIANT.PM4_WITHOUT_PLUGIN,
    withPlugin: includePlugin,
  };
}

/**
 * Drops HTTP userinfo from every URL in a rendered prompt, with the same two passes as
 * stripUrlUserInfo() but keeping the text's whitespace and line breaks.
 * @param {string} content
 * @returns {string}
 */
export function redactUrlUserInfoInText(content) {
  return String(content ?? "")
    .replace(/:\/\/[^/\s:@]+:[^/\s@]+@/g, "://")
    .replace(/:\/\/[^/\s@]+@/g, "://");
}

/**
 * Request body for the render endpoint. Neither the Git token nor URL userinfo is sent: they must
 * not reach the prompt.
 * @param {object} options Same options as buildMcpSetupPrompt()
 * @returns {object}
 */
export function buildSetupPromptPayload({
  origin,
  repoUrl = "",
  branch = "",
  pluginMode = "create",
  profile = "pm4",
  pluginName = "",
  withPlugin,
  designerProjectId = "",
  designerProjectTitle = "",
}) {
  const resolved = resolveSetupPromptVariant({ profile, withPlugin });

  return {
    scenario: "setup",
    variant: resolved.variant,
    profile,
    with_plugin: resolved.withPlugin,
    pm_base_url: origin,
    repo_url: resolved.withPlugin ? stripUrlUserInfo(repoUrl) : "",
    branch: resolved.withPlugin ? branch : "",
    plugin_mode: pluginMode === "existing" ? "existing" : "create",
    plugin_name: resolved.withPlugin ? pluginName : "",
    designer_project_id: String(designerProjectId ?? ""),
    designer_project_title: designerProjectTitle || "",
  };
}

/**
 * @param {object} options Same options as buildMcpSetupPrompt()
 * @param {object} [client] axios-like client; defaults to ProcessMaker.apiClient
 * @returns {Promise<string>}
 */
export async function renderMcpSetupPrompt(options, client = window.ProcessMaker?.apiClient) {
  if (!client) {
    return buildMcpSetupPrompt(options);
  }

  try {
    const { data } = await client.post(PROMPT_RENDER_PATH, buildSetupPromptPayload(options));
    if (typeof data?.content === "string" && data.content.trim() !== "") {
      return redactUrlUserInfoInText(data.content);
    }
  } catch (error) {
    // eslint-disable-next-line no-console
    console.warn("MCP Studio prompt render failed, using the local setup prompt.", error);
  }

  return buildMcpSetupPrompt(options);
}

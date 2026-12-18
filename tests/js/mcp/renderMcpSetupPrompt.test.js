import { buildMcpSetupPrompt } from "../../../resources/js/admin/plugins/mcpSetupPrompt";
import {
  PROMPT_RENDER_PATH,
  SETUP_PROMPT_VARIANT,
  buildSetupPromptPayload,
  renderMcpSetupPrompt,
  resolveSetupPromptVariant,
} from "../../../resources/js/mcp/renderMcpSetupPrompt";

const origin = "https://pm4.test";

describe("resolveSetupPromptVariant", () => {
  it.each([
    [{ profile: "pm4-classic", withPlugin: false }, SETUP_PROMPT_VARIANT.PM4_WITHOUT_PLUGIN, false],
    [{ profile: "pm4-classic" }, SETUP_PROMPT_VARIANT.PM4_WITHOUT_PLUGIN, false],
    [{ profile: "pm4" }, SETUP_PROMPT_VARIANT.PM4_WITH_PLUGIN, true],
    [{ profile: "pm4", withPlugin: true }, SETUP_PROMPT_VARIANT.PM4_WITH_PLUGIN, true],
    [{ profile: "migration", withPlugin: true }, SETUP_PROMPT_VARIANT.MIGRATION_WITH_PLUGIN, true],
    [{ profile: "migration", withPlugin: false }, SETUP_PROMPT_VARIANT.MIGRATION_WITHOUT_PLUGIN, false],
  ])("maps %o to %s", (input, variant, withPlugin) => {
    expect(resolveSetupPromptVariant(input)).toEqual({ variant, withPlugin });
  });
});

describe("buildSetupPromptPayload", () => {
  it("sends the plugin fields for a plugin workspace", () => {
    expect(buildSetupPromptPayload({
      origin,
      profile: "pm4",
      withPlugin: true,
      repoUrl: "https://github.com/org/x.git",
      branch: "dev",
      pluginName: "x",
      designerProjectId: 44,
      designerProjectTitle: "Finance",
    })).toEqual({
      scenario: "setup",
      variant: SETUP_PROMPT_VARIANT.PM4_WITH_PLUGIN,
      profile: "pm4",
      with_plugin: true,
      pm_base_url: origin,
      repo_url: "https://github.com/org/x.git",
      branch: "dev",
      plugin_mode: "create",
      plugin_name: "x",
      designer_project_id: "44",
      designer_project_title: "Finance",
    });
  });

  it("drops the plugin fields for a platform-only workspace", () => {
    const payload = buildSetupPromptPayload({
      origin,
      profile: "pm4-classic",
      withPlugin: false,
      repoUrl: "https://github.com/org/x.git",
      pluginName: "x",
    });

    expect(payload.variant).toBe(SETUP_PROMPT_VARIANT.PM4_WITHOUT_PLUGIN);
    expect(payload.repo_url).toBe("");
    expect(payload.plugin_name).toBe("");
  });

  it("never sends a git token", () => {
    const payload = buildSetupPromptPayload({ origin, gitToken: "ghp_secret" });

    expect(JSON.stringify(payload)).not.toContain("ghp_secret");
  });

  it.each([
    "https://user:ghp_secret@github.com/org/x.git",
    "https://ghp_secret@github.com/org/x.git",
  ])("strips userinfo from repo_url %s", (repoUrl) => {
    const payload = buildSetupPromptPayload({ origin, profile: "pm4", withPlugin: true, repoUrl });

    expect(payload.repo_url).toBe("https://github.com/org/x.git");
    expect(JSON.stringify(payload)).not.toContain("ghp_secret");
  });
});

describe("renderMcpSetupPrompt", () => {
  const options = { origin, profile: "pm4-classic", withPlugin: false };

  it("returns the content rendered by the endpoint", async () => {
    const client = { post: jest.fn().mockResolvedValue({ data: { content: "RENDERED" } }) };

    await expect(renderMcpSetupPrompt(options, client)).resolves.toBe("RENDERED");
    expect(client.post).toHaveBeenCalledWith(PROMPT_RENDER_PATH, buildSetupPromptPayload(options));
  });

  it("redacts URL userinfo from the rendered content", async () => {
    const content = "PLUGIN_REPO=https://user:ghp_secret@github.com/org/x.git\n\nclone https://ghp_secret@gitlab.com/o/r";
    const client = { post: jest.fn().mockResolvedValue({ data: { content } }) };

    await expect(renderMcpSetupPrompt(options, client)).resolves.toBe(
      "PLUGIN_REPO=https://github.com/org/x.git\n\nclone https://gitlab.com/o/r",
    );
  });

  it("falls back to the local builder when the endpoint fails", async () => {
    const warn = jest.spyOn(console, "warn").mockImplementation(() => {});
    const client = { post: jest.fn().mockRejectedValue(new Error("404")) };

    await expect(renderMcpSetupPrompt(options, client)).resolves.toBe(buildMcpSetupPrompt(options));
    warn.mockRestore();
  });

  it("falls back to the local builder when the endpoint returns no content", async () => {
    const client = { post: jest.fn().mockResolvedValue({ data: {} }) };

    await expect(renderMcpSetupPrompt(options, client)).resolves.toBe(buildMcpSetupPrompt(options));
  });
});

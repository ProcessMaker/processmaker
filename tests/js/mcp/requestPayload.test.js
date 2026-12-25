import buildRequestPayload, { hasProcessStrategy } from "../../../resources/js/mcp/requestPayload";

const context = (overrides = {}) => ({
  assetType: "Screen", assetId: 7, assetName: "Form", designerProjectId: 4, designerProjectTitle: "PTO", ...overrides,
});

const input = (overrides = {}) => ({
  origin: "https://pm.test",
  context: context(),
  userRequest: "Improve it",
  attachmentNames: ["spec.pdf"],
  improveAction: "improve_independent",
  isCreateProjectMode: false,
  improvementType: "advanced",
  setupProfile: "pm4-classic",
  pluginName: "demo",
  repoUrl: "https://user:secret@github.com/org/demo.git",
  branch: " main ",
  ...overrides,
});

describe("buildRequestPayload", () => {
  it("improves an existing asset with a plugin when capabilities are advanced", () => {
    expect(buildRequestPayload(input())).toEqual({
      scenario: "request",
      project_type: "pm4",
      capabilities: "advanced",
      pm_base_url: "https://pm.test",
      project: { id: 4, title: "PTO" },
      plugin: { repository_url: "https://github.com/org/demo.git", branch: "main" },
      request: {
        action: "improve",
        text: "Improve it",
        attachments: ["spec.pdf"],
        asset: { type: "screen", id: 7, name: "Form" },
      },
    });
  });

  it("improves an existing asset without plugin values when capabilities are standard", () => {
    expect(buildRequestPayload(input({ improvementType: "standard" }))).toEqual({
      scenario: "request",
      project_type: "pm4",
      capabilities: "standard",
      pm_base_url: "https://pm.test",
      project: { id: 4, title: "PTO" },
      request: {
        action: "improve",
        text: "Improve it",
        attachments: ["spec.pdf"],
        asset: { type: "screen", id: 7, name: "Form" },
      },
    });
  });

  it.each([
    ["Process", "improve_independent"],
    ["Project", "improve_independent"],
    ["Screen", "improve"],
    ["Script", "improve"],
  ])("uses the chosen strategy only where it applies: %s", (assetType, action) => {
    const asset = context({ assetType });

    expect(buildRequestPayload(input({ context: asset })).request.action).toBe(action);
    expect(buildRequestPayload(input({ context: asset, improveAction: "improve" })).request.action).toBe("improve");
    expect(hasProcessStrategy(asset)).toBe(action === "improve_independent");
  });

  it("sends the project and no asset when the whole project is improved", () => {
    const payload = buildRequestPayload(input({
      context: context({ assetType: "Project", assetId: 42, assetName: "Portal", designerProjectId: "" }),
    }));

    expect(payload.project).toEqual({ id: 42, title: "Portal" });
    expect(payload.request.asset).toBeNull();
  });

  it.each(["", null, undefined, "1,2"])("sends no project for a global asset (%p)", (designerProjectId) => {
    // The listing falls back to the category name as the title.
    const payload = buildRequestPayload(input({
      context: context({ designerProjectId, designerProjectTitle: "Uncategorized" }),
    }));

    expect(payload.project).toBeNull();
    expect(payload.request.asset.id).toBe(7);
  });

  describe("when a project was just created", () => {
    const created = (overrides) => buildRequestPayload(input({
      isCreateProjectMode: true,
      context: context({ assetType: "Project", assetId: 42, assetName: "Portal" }),
      ...overrides,
    }));

    it("asks to build it, without a plugin", () => {
      expect(created()).toEqual({
        scenario: "request",
        project_type: "pm4",
        capabilities: "standard",
        pm_base_url: "https://pm.test",
        project: { id: 42, title: "Portal" },
        request: { action: "build", text: "Improve it", attachments: ["spec.pdf"] },
      });
    });

    it("adds the repository without credentials for an advanced type", () => {
      expect(created({ setupProfile: "migration" })).toMatchObject({
        project_type: "migration",
        capabilities: "advanced",
        plugin: { repository_url: "https://github.com/org/demo.git", branch: "main" },
      });
      expect(created({ setupProfile: "pm4" }).plugin).not.toHaveProperty("name");
    });

    it("sends the plugin name while there is no repository", () => {
      expect(created({ setupProfile: "pm4", repoUrl: "", branch: "" }).plugin).toEqual({ name: "demo" });
    });
  });
});

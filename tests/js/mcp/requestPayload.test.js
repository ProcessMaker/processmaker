import buildRequestPayload from "../../../resources/js/mcp/requestPayload";

const input = (overrides = {}) => ({
  origin: "https://pm.test",
  context: {
    assetType: "Screen", assetId: 7, assetName: "Form", designerProjectId: 4, designerProjectTitle: "",
  },
  userRequest: "Improve it",
  attachmentNames: ["spec.pdf"],
  processStrategy: "create_independent",
  isCreateProjectMode: false,
  improvementType: "pm4-improvement-with-plugin",
  setupProfile: "pm4-classic",
  pluginName: "demo",
  repoUrl: "https://user:secret@github.com/org/demo.git",
  branch: " main ",
  ...overrides,
});

describe("buildRequestPayload", () => {
  it("sends the improvement type for an existing asset, and no setup", () => {
    expect(buildRequestPayload(input())).toEqual({
      scenario: "request",
      pm_base_url: "https://pm.test",
      asset_type: "screen",
      asset_id: 7,
      asset_name: "Form",
      designer_project_id: 4,
      designer_project_title: "",
      user_request: "Improve it",
      attachment_names: ["spec.pdf"],
      process_strategy: "create_independent",
      improvement_type: "pm4-improvement-with-plugin",
    });
  });

  it("sends the variant and no improvement type when creating a project", () => {
    const payload = buildRequestPayload(input({ isCreateProjectMode: true }));

    expect(payload.variant).toBe("pm4-without-plugin");
    expect(payload.designer_project_title).toBe("Form");
    expect(payload).not.toHaveProperty("improvement_type");
    expect(payload).not.toHaveProperty("plugin_name");
  });

  it("adds the plugin values for a type with a plugin, without credentials", () => {
    const payload = buildRequestPayload(input({ isCreateProjectMode: true, setupProfile: "pm4" }));

    expect(payload).toMatchObject({
      variant: "pm4-with-plugin",
      plugin_name: "demo",
      repo_url: "https://github.com/org/demo.git",
      branch: "main",
      plugin_mode: "create",
    });
  });
});

import {
  buildAiStudioMcpPrompt,
  PROCESS_STRATEGY,
} from "../../../resources/js/mcp/buildAiStudioMcpPrompt";

describe("buildAiStudioMcpPrompt", () => {
  const baseInput = {
    origin: "https://pm4.test",
    assetType: "Process",
    assetId: 123,
    assetName: "Purchase Approval",
    designerProjectTitle: "Finance",
    designerProjectId: 42,
    userRequest: "Add manager approval",
    attachmentNames: ["spec.json"],
    processStrategy: PROCESS_STRATEGY.UPDATE_EXISTING,
  };

  it("includes asset context, request, attachments and strategy", () => {
    const prompt = buildAiStudioMcpPrompt(baseInput);
    expect(prompt).toContain("AI STUDIO MCP");
    expect(prompt).toContain("Asset type: Process");
    expect(prompt).toContain("Asset ID: 123");
    expect(prompt).toContain("Asset name: Purchase Approval");
    expect(prompt).toContain("Designer project: Finance");
    expect(prompt).toContain("Designer project ID: 42");
    expect(prompt).toContain("Add manager approval");
    expect(prompt).toContain("spec.json");
    expect(prompt).not.toContain("PLUGINS");
    expect(prompt).toContain("Update Existing Process");
    expect(prompt).toContain("https://pm4.test/mcp/mcp-studio");
  });

  it("defaults attachments to None and strategy to create independent", () => {
    const prompt = buildAiStudioMcpPrompt({
      ...baseInput,
      attachmentNames: [],
      processStrategy: PROCESS_STRATEGY.CREATE_INDEPENDENT,
    });
    expect(prompt).toContain("ATTACHMENTS\nNone");
    expect(prompt).toContain("Create Independent Process");
  });
});
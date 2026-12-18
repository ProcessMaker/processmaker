import { buildSuggestionChips } from "../../../resources/js/mcp/aiStudioMcpSuggestions";

const t = (key, replacements = {}) => {
  let out = key;
  Object.entries(replacements).forEach(([name, value]) => {
    out = out.replace(new RegExp(`\\{\\{${name}\\}\\}`, "g"), value);
  });
  return out;
};

describe("buildSuggestionChips", () => {
  it("includes asset name in prompts and a process-specific fourth chip", () => {
    const chips = buildSuggestionChips({
      assetType: "Process",
      assetName: "Purchase Approval",
      translate: t,
    });
    expect(chips).toHaveLength(4);
    expect(chips[3].label).toBe("Add approval");
    expect(chips[0].text).toContain("Purchase Approval");
  });

  it("uses screen-specific fourth chip", () => {
    const chips = buildSuggestionChips({
      assetType: "Screen",
      assetName: "Request Form",
      translate: t,
    });
    expect(chips[3].label).toBe("Improve form");
  });

  it("omits migration chip in create-project mode when migration is disabled", () => {
    const chips = buildSuggestionChips({
      assetType: "Project",
      assetName: "Portal",
      translate: t,
      mode: "create-project",
      migrationEnabled: false,
    });
    expect(chips.map((chip) => chip.id)).not.toContain("setup-migration");
    expect(chips).toHaveLength(3);
  });

  it("includes migration chip when migration is enabled", () => {
    const chips = buildSuggestionChips({
      assetType: "Project",
      assetName: "Portal",
      translate: t,
      mode: "create-project",
      migrationEnabled: true,
    });
    expect(chips.map((chip) => chip.id)).toContain("setup-migration");
    expect(chips).toHaveLength(4);
  });
});
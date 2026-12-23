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

  it("leaves the choice of controls to the improvement type in the Improve form chip", () => {
    const chips = buildSuggestionChips({ assetType: "Screen", assetName: "Request Form", translate: t });
    expect(chips[3].text).not.toMatch(/standard Screen Builder controls/i);
  });

  describe("in create-project mode", () => {
    const chipsFor = (migrationEnabled) => buildSuggestionChips({
      assetType: "Project",
      assetName: "Portal",
      translate: t,
      mode: "create-project",
      migrationEnabled,
    });

    it("offers only the PM4 types when migration is disabled", () => {
      const chips = chipsFor(false);
      expect(chips.map((chip) => chip.setupProfile)).toEqual(["pm4-classic", "pm4", undefined]);
      expect(chips.map((chip) => chip.label)).toEqual(["PM4 Project", "PM4 Advanced Project", "Plan work"]);
    });

    it("offers the four project types when migration is enabled", () => {
      const chips = chipsFor(true);
      expect(chips.map((chip) => chip.setupProfile)).toEqual([
        "pm4-classic",
        "pm4",
        "migration-classic",
        "migration",
        undefined,
      ]);
      expect(chips.map((chip) => chip.label)).toEqual([
        "PM4 Project",
        "PM4 Advanced Project",
        "PM3 to PM4 Migration",
        "PM3 to PM4 Advanced Migration",
        "Plan work",
      ]);
    });

    it("says that no plugin is used in the chips without one, and asks for the Vue plugin in the Advanced ones", () => {
      const byType = Object.fromEntries(chipsFor(true).map((chip) => [chip.setupProfile, chip.text]));
      expect(byType["pm4-classic"]).toMatch(/without a plugin/i);
      expect(byType["migration-classic"]).toMatch(/without a plugin/i);
      expect(byType.pm4).toMatch(/Vue plugin/i);
      expect(byType.pm4).not.toMatch(/without a plugin/i);
      expect(byType.migration).toMatch(/with a Vue plugin/i);
      expect(byType.migration).not.toMatch(/without a plugin/i);
    });

    it("keeps the selected project type when Plan work is used", () => {
      const plan = chipsFor(true).find((chip) => chip.id === "plan");
      expect(plan.setupProfile).toBeUndefined();
    });
  });
});

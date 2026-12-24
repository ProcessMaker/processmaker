import { DEFAULT_IMPROVEMENT_TYPE, IMPROVEMENT_TYPES } from "../../../resources/js/mcp/improvementTypes";

describe("improvement types", () => {
  it("offers the two capabilities of mcp-studio", () => {
    expect(IMPROVEMENT_TYPES.map((type) => [type.value, type.label])).toEqual([
      ["standard", "PM4 Improvement"],
      ["advanced", "PM4 Advanced Improvement"],
    ]);
  });

  it("selects PM4 Improvement by default", () => {
    expect(DEFAULT_IMPROVEMENT_TYPE).toBe("standard");
  });

  it("says whether each type needs a plugin", () => {
    const [native, advanced] = IMPROVEMENT_TYPES.map((type) => type.description);
    expect(native).toContain("No plugin required.");
    expect(advanced).toContain("Plugin required.");
  });
});

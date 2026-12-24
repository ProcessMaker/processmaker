import { DEFAULT_IMPROVEMENT_TYPE, IMPROVEMENT_TYPES } from "../../../resources/js/mcp/improvementTypes";

describe("improvement types", () => {
  it("offers the two mcp-studio templates", () => {
    expect(IMPROVEMENT_TYPES.map((type) => [type.value, type.label])).toEqual([
      ["pm4-improvement-without-plugin", "PM4 Improvement"],
      ["pm4-improvement-with-plugin", "PM4 Advanced Improvement"],
    ]);
  });

  it("selects PM4 Improvement by default", () => {
    expect(DEFAULT_IMPROVEMENT_TYPE).toBe("pm4-improvement-without-plugin");
  });

  it("says whether each type needs a plugin", () => {
    const [native, advanced] = IMPROVEMENT_TYPES.map((type) => type.description);
    expect(native).toContain("No plugin required.");
    expect(advanced).toContain("Plugin required.");
  });
});

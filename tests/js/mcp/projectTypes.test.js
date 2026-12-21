import {
  availableProjectTypes,
  DEFAULT_PROJECT_TYPE,
  findProjectType,
  PROJECT_TYPES,
  projectTypeUsesPlugin,
} from "../../../resources/js/mcp/projectTypes";

describe("projectTypes", () => {
  it.each([
    ["pm4-classic", "PM4 Project", "pm4-without-plugin", false, false],
    ["pm4", "PM4 Advanced Project", "pm4-with-plugin", true, false],
    ["migration-classic", "PM3 to PM4 Migration", "migration-without-plugin", false, true],
    ["migration", "PM3 to PM4 Advanced Migration", "migration-with-plugin", true, true],
  ])("defines %s", (value, label, variant, withPlugin, migration) => {
    expect(findProjectType(value)).toMatchObject({
      label,
      variant,
      withPlugin,
      migration,
    });
  });

  it("lists the four types in display order and starts on PM4 Project", () => {
    expect(PROJECT_TYPES.map((type) => type.value)).toEqual(["pm4-classic", "pm4", "migration-classic", "migration"]);
    expect(DEFAULT_PROJECT_TYPE).toBe("pm4-classic");
  });

  it("says in the note whether a plugin is needed", () => {
    PROJECT_TYPES.forEach((type) => {
      expect(type.note).toBe(type.withPlugin ? "Plugin required for Vue components" : "No plugin required");
    });
  });

  it("hides the migration types while the migration flag is off", () => {
    expect(availableProjectTypes(false).map((type) => type.value)).toEqual(["pm4-classic", "pm4"]);
    expect(availableProjectTypes(true)).toHaveLength(4);
  });

  it("knows which types create a plugin", () => {
    expect(projectTypeUsesPlugin("pm4-classic")).toBe(false);
    expect(projectTypeUsesPlugin("migration-classic")).toBe(false);
    expect(projectTypeUsesPlugin("pm4")).toBe(true);
    expect(projectTypeUsesPlugin("migration")).toBe(true);
    expect(projectTypeUsesPlugin("unknown")).toBe(false);
  });

  it("has a variant for every type, with no repeats", () => {
    const variants = PROJECT_TYPES.map((type) => type.variant);
    expect(new Set(variants).size).toBe(variants.length);
  });
});

/**
 * The project types the user can pick for the agent setup. Each one is a pair of choices that mcp-studio
 * receives apart: the project type (`pm4` or `migration`) and the capabilities (`standard`, without a plugin,
 * or `advanced`).
 *
 * `value` is what the screens keep in their state. The values `pm4-classic`, `pm4` and `migration`
 * were already in use; `migration-classic` is the migration without a plugin (the name of its
 * skills profile in mcp-studio).
 */
export const PROJECT_TYPES = [
  {
    value: "pm4-classic",
    label: "PM4 Project",
    note: "No plugin required",
    projectType: "pm4",
    capabilities: "standard",
  },
  {
    value: "pm4",
    label: "PM4 Advanced Project",
    note: "Plugin required for Vue components",
    projectType: "pm4",
    capabilities: "advanced",
  },
  {
    value: "migration-classic",
    label: "PM3 to PM4 Migration",
    note: "No plugin required",
    projectType: "migration",
    capabilities: "standard",
  },
  {
    value: "migration",
    label: "PM3 to PM4 Advanced Migration",
    note: "Plugin required for Vue components",
    projectType: "migration",
    capabilities: "advanced",
  },
];

export const DEFAULT_PROJECT_TYPE = "pm4-classic";

export function findProjectType(value) {
  return PROJECT_TYPES.find((type) => type.value === value);
}

/**
 * @param {boolean} migrationEnabled PM3_TO_PM4_MIGRATION_ENABLED
 * @returns {typeof PROJECT_TYPES} the types the user may pick, in display order
 */
export function availableProjectTypes(migrationEnabled) {
  return PROJECT_TYPES.filter((type) => migrationEnabled || type.projectType !== "migration");
}

/** Whether this type works with a plugin, so it needs the repository and plugin name. */
export function projectTypeUsesPlugin(value) {
  return findProjectType(value)?.capabilities === "advanced";
}

/**
 * The project types the user can pick for the agent setup. This is the only place that knows
 * which of them need a plugin and which prompt variant of mcp-studio each one uses.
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
    variant: "pm4-without-plugin",
    withPlugin: false,
    migration: false,
  },
  {
    value: "pm4",
    label: "PM4 Advanced Project",
    note: "Plugin required for Vue components",
    variant: "pm4-with-plugin",
    withPlugin: true,
    migration: false,
  },
  {
    value: "migration-classic",
    label: "PM3 to PM4 Migration",
    note: "No plugin required",
    variant: "migration-without-plugin",
    withPlugin: false,
    migration: true,
  },
  {
    value: "migration",
    label: "PM3 to PM4 Advanced Migration",
    note: "Plugin required for Vue components",
    variant: "migration-with-plugin",
    withPlugin: true,
    migration: true,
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
  return PROJECT_TYPES.filter((type) => migrationEnabled || !type.migration);
}

/** Whether the setup of this type creates a plugin, so it needs the repository and plugin name. */
export function projectTypeUsesPlugin(value) {
  return findProjectType(value)?.withPlugin === true;
}

/**
 * The improvement types the user can pick for an existing asset. Each value is the `improvement_type`
 * of mcp-studio, which renders the prompt template with the same name.
 */
export const IMPROVEMENT_TYPES = [
  {
    value: "pm4-improvement-without-plugin",
    label: "PM4 Improvement",
    description: "Improve existing assets using native PM4 capabilities. No plugin required.",
  },
  {
    value: "pm4-improvement-with-plugin",
    label: "PM4 Advanced Improvement",
    description: "Enhance existing assets using advanced capabilities, including Vue components and custom functionality. "
      + "Plugin required.",
  },
];

export const DEFAULT_IMPROVEMENT_TYPE = "pm4-improvement-without-plugin";

/**
 * The improvement types the user can pick for an existing asset. Each value is the `capabilities` that
 * mcp-studio receives.
 */
export const IMPROVEMENT_TYPES = [
  {
    value: "standard",
    label: "PM4 Improvement",
    description: "Improve existing assets using native PM4 capabilities. No plugin required.",
  },
  {
    value: "advanced",
    label: "PM4 Advanced Improvement",
    description: "Enhance existing assets using advanced capabilities, including Vue components and custom functionality. "
      + "Plugin required.",
  },
];

export const DEFAULT_IMPROVEMENT_TYPE = "standard";

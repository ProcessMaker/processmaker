/**
 * Quick-start prompts for the AI Studio MCP composer (by designer asset type).
 *
 * @param {object} options
 * @param {string} [options.assetType] Process | Screen | Script | Project
 * @param {string} [options.assetName]
 * @param {(key: string, replacements?: Record<string, string>) => string} options.translate
 * @param {boolean} [options.migrationEnabled] PM3_TO_PM4_MIGRATION_ENABLED
 * @returns {Array<{ id: string, label: string, text: string }>}
 */
export function buildSuggestionChips({
  assetType = "Process",
  assetName = "",
  translate,
  mode = "",
  migrationEnabled = false,
}) {
  const t = translate;
  const name = assetName.trim() || t("this asset");

  if (mode === "create-project") {
    return buildNewProjectSuggestionChips({ name, translate: t, migrationEnabled });
  }

  const typeKey = String(assetType || "Process").toLowerCase();

  const chips = [
    {
      id: "refine",
      label: t("Refine"),
      text: t(
        "Review {{name}} and propose refinements for clarity, naming, and ProcessMaker best practices. List concrete edits before making changes.",
        { name },
      ),
    },
    {
      id: "draft",
      label: t("Draft changes"),
      text: t(
        "Draft the changes needed for {{name}}. Describe the goal, what to add or change, and how we will verify it works.",
        { name },
      ),
    },
    {
      id: "summarize",
      label: t("Summarize"),
      text: t(
        "Summarize what {{name}} does today, its dependencies, and the top improvements we should prioritize.",
        { name },
      ),
    },
  ];

  const fourth = fourthChipByType[typeKey] || fourthChipByType.process;
  chips.push(fourth({ t, name }));

  return chips;
}

const fourthChipByType = {
  process: ({ t, name }) => ({
    id: "approval",
    label: t("Add approval"),
    text: t(
      "Add an approval step to {{name}} with assignees, due dates, and email notifications. Specify the business rule (for example amount or role):",
      { name },
    ),
  }),
  project: ({ t, name }) => ({
    id: "plan",
    label: t("Plan work"),
    text: t(
      "For designer project {{name}}, outline processes, screens, and scripts to create or update. Tie each item to a clear outcome:",
      { name },
    ),
  }),
  screen: ({ t, name }) => ({
    id: "form",
    label: t("Improve form"),
    text: t(
      "Improve screen {{name}}: fields, validation, labels, and layout. Use standard Screen Builder controls only:",
      { name },
    ),
  }),
  script: ({ t, name }) => ({
    id: "harden",
    label: t("Harden script"),
    text: t(
      "Review script {{name}} for error handling, inputs and outputs, logging, and run-as settings:",
      { name },
    ),
  }),
};

/** Quick starts after creating a designer project (replaces generic refine/draft chips). */
function buildNewProjectSuggestionChips({ name, translate: t, migrationEnabled = false }) {
  const project = name || t("this project");
  const chips = [
    {
      id: "setup-pm4-classic",
      label: t("PM4 platform"),
      text: t(
        "Set up designer project {{name}} on PM4 (platform-only, no Vue plugin). Outline the first processes, screens, and data we should create:",
        { name: project },
      ),
      setupProfile: "pm4-classic",
    },
    {
      id: "setup-pm4-vue",
      label: t("PM4 + Vue plugin"),
      text: t(
        "Scaffold a Vue plugin for {{name}} with package-skeleton. Describe custom UI, integrations, and repository preferences:",
        { name: project },
      ),
      setupProfile: "pm4",
    },
  ];

  if (migrationEnabled) {
    chips.push({
      id: "setup-migration",
      label: t("PM3 → PM4"),
      text: t(
        "Migrate an existing PM3 workflow into {{name}} on PM4. Summarize the PM3 scope, roles, and forms to port:",
        { name: project },
      ),
      setupProfile: "migration",
    });
  }

  chips.push({
    id: "plan",
    label: t("Plan work"),
    text: t(
      "For designer project {{name}}, outline processes, screens, and scripts to create or update. Tie each item to a clear outcome:",
      { name: project },
    ),
    setupProfile: "pm4-classic",
  });

  return chips;
}
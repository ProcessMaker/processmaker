import { availableProjectTypes } from "./projectTypes";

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

/** The request text each project type starts with. Keys are literal so the translation tooling can find them. */
const projectTypeTexts = {
  "pm4-classic": ({ t, name }) => t(
    "Set up designer project {{name}} on PM4 without a plugin. Outline the first processes, screens, and data we should create:",
    { name },
  ),
  pm4: ({ t, name }) => t(
    "Scaffold a Vue plugin for {{name}} with package-skeleton. Describe custom UI, integrations, and repository preferences:",
    { name },
  ),
  "migration-classic": ({ t, name }) => t(
    "Migrate an existing PM3 workflow into {{name}} on PM4, without a plugin. Summarize the PM3 scope, roles, and forms to port:",
    { name },
  ),
  migration: ({ t, name }) => t(
    "Migrate a PM3 workflow into {{name}} on PM4 with a Vue plugin. Summarize the PM3 scope, roles, forms to port, and Vue components:",
    { name },
  ),
};

/**
 * Quick starts after creating a designer project (replaces generic refine/draft chips): one per project type,
 * then "Plan work", which keeps the project type the user already selected.
 */
function buildNewProjectSuggestionChips({ name, translate: t, migrationEnabled = false }) {
  const project = name || t("this project");
  const chips = availableProjectTypes(migrationEnabled).map((type) => ({
    id: `setup-${type.value}`,
    label: t(type.label),
    text: projectTypeTexts[type.value]({ t, name: project }),
    setupProfile: type.value,
  }));

  chips.push({
    id: "plan",
    label: t("Plan work"),
    text: t(
      "For designer project {{name}}, outline processes, screens, and scripts to create or update. Tie each item to a clear outcome:",
      { name: project },
    ),
  });

  return chips;
}

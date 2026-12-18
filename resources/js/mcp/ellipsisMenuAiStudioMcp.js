import { AI_STUDIO_SPARKLES_ICON } from "./aiStudioMcpIcons";
import { isMcpStudioAvailable } from "./aiStudioMcpRegistry";

export const AI_STUDIO_MCP_MENU_VALUE = "ai-studio-mcp";

export const AI_STUDIO_MCP_MENU_ACTION = {
  value: AI_STUDIO_MCP_MENU_VALUE,
  content: "AI Studio MCP",
  image: AI_STUDIO_SPARKLES_ICON,
  contentClass: "ai-studio-mcp-menu-label",
  permission: "",
  dataTest: "ai-studio-mcp-menu",
};

/** First match wins — same slot as Screen (right after Configure). */
const INSERT_AFTER_ANCHOR_PRIORITY = [
  "edit-item",
  "configure-item",
  "edit-screen",
  "open-in-modeler",
  "edit-script",
  "edit-launchpad",
];

const ADD_TO_BUNDLE_ACTION = {
  value: "add-to-bundle",
  content: "Add to Bundle",
  icon: "fp-add-outlined",
  permission: "admin",
  emit_on_root: "add-to-bundle",
};

/**
 * @param {object[]} actions
 * @param {{ placement?: 'after-primary' | 'start' }} [options]
 * @returns {object[]}
 */
export function augmentActionsWithAiStudioMcp(actions, options = {}) {
  const placement = options.placement || "after-primary";

  if (!isMcpStudioAvailable() || !Array.isArray(actions)) {
    return actions;
  }

  if (actions.some((action) => action.value === AI_STUDIO_MCP_MENU_VALUE)) {
    return actions;
  }

  if (placement === "start") {
    return [
      { ...AI_STUDIO_MCP_MENU_ACTION },
      { value: "divider" },
      ...actions,
    ];
  }

  let insertIndex = -1;
  INSERT_AFTER_ANCHOR_PRIORITY.some((anchor) => {
    const idx = actions.findIndex((action) => action.value === anchor);
    if (idx !== -1) {
      insertIndex = idx + 1;
      return true;
    }
    return false;
  });
  if (insertIndex === -1) {
    insertIndex = Math.min(2, actions.length);
  }

  const useInlineDivider = options.withInlineDivider !== false;
  const needsDivider = useInlineDivider
    && insertIndex > 0
    && actions[insertIndex - 1]?.value !== "divider";
  const block = needsDivider
    ? [{ value: "divider" }, { ...AI_STUDIO_MCP_MENU_ACTION }]
    : [{ ...AI_STUDIO_MCP_MENU_ACTION }];

  return [
    ...actions.slice(0, insertIndex),
    ...block,
    ...actions.slice(insertIndex),
  ];
}

/**
 * Move one menu action directly after an anchor (e.g. Configure after Open in Modeler).
 * @param {object[]} actions
 * @param {string} actionValue
 * @param {string} anchorValue
 * @returns {object[]}
 */
export function moveMenuActionAfterAnchor(actions, actionValue, anchorValue) {
  if (!Array.isArray(actions)) {
    return actions;
  }
  const list = [...actions];
  const fromIndex = list.findIndex((action) => action.value === actionValue);
  if (fromIndex === -1) {
    return list;
  }
  const [item] = list.splice(fromIndex, 1);
  const anchorIndex = list.findIndex((action) => action.value === anchorValue);
  const insertAt = anchorIndex >= 0 ? anchorIndex + 1 : list.length;
  list.splice(insertAt, 0, item);
  return list;
}

const LEGACY_BUNDLE_INSERT_INDEX = 7;

function insertBundleAction(actions, bundleAction, index) {
  if (!bundleAction || actions.some((action) => action.value === "add-to-bundle")) {
    return actions;
  }
  return actions.toSpliced(index, 0, bundleAction);
}

/**
 * Process listing: Configure → AI Studio MCP → Add to Bundle (matches Screen listing).
 * Without MCP, the legacy order is kept (Add to Bundle at index 7, no reordering).
 * @param {object[]} processActions
 * @param {object} [bundleAction]
 * @returns {object[]}
 */
export function buildProcessListingMenuActions(processActions, bundleAction = ADD_TO_BUNDLE_ACTION) {
  if (!Array.isArray(processActions)) {
    return processActions;
  }
  if (!isMcpStudioAvailable()) {
    return insertBundleAction(processActions, bundleAction, LEGACY_BUNDLE_INSERT_INDEX);
  }
  let actions = moveMenuActionAfterAnchor(
    processActions,
    "edit-item",
    "open-in-modeler",
  );
  actions = augmentActionsWithAiStudioMcp(actions, { withInlineDivider: false });
  const hasAiStudio = actions.some(
    (action) => action.value === AI_STUDIO_MCP_MENU_VALUE,
  );
  if (hasAiStudio) {
    actions = moveMenuActionAfterAnchor(
      actions,
      "add-to-project",
      AI_STUDIO_MCP_MENU_VALUE,
    );
  }
  const projectIndex = actions.findIndex(
    (action) => action.value === "add-to-project",
  );
  const insertBundleAt = projectIndex >= 0 ? projectIndex + 1 : LEGACY_BUNDLE_INSERT_INDEX;
  return insertBundleAction(actions, bundleAction, insertBundleAt);
}
/**
 * Body of the AI Studio MCP request for POST mcp-studio/prompts/render.
 */
import { findProjectType } from "./projectTypes";
import { stripUrlUserInfo } from "./repoUrl";

/** What the user can do with an existing process or project. Screens and scripts are always improved in place. */
export const IMPROVE_ACTIONS = {
  UPDATE_EXISTING: "improve",
  CREATE_INDEPENDENT: "improve_independent",
};

const ASSET_TYPES_WITH_STRATEGY = ["process", "project"];

const assetTypeOf = (context) => String(context?.assetType || "").toLowerCase();

/** Whether the user chooses between updating the asset and creating an independent process. */
export function hasProcessStrategy(context) {
  return ASSET_TYPES_WITH_STRATEGY.includes(assetTypeOf(context));
}

/** The Designer project of the asset, or null for a global asset. */
function projectOf(context) {
  if (assetTypeOf(context) === "project") {
    return { id: Number(context.assetId), title: context.assetName };
  }
  // Without an id the title may be a category name, which is not a project.
  const id = Number(context.designerProjectId);

  return Number.isInteger(id) && id > 0 ? { id, title: context.designerProjectTitle || "" } : null;
}

/** The repository already has the plugin name, so the name is only sent without one. */
function pluginOf({ pluginName, repoUrl, branch }) {
  const repositoryUrl = stripUrlUserInfo(repoUrl);
  const plugin = repositoryUrl ? { repository_url: repositoryUrl } : { name: pluginName };
  const pluginBranch = String(branch ?? "").trim();

  return pluginBranch ? { ...plugin, branch: pluginBranch } : plugin;
}

function buildNewProjectPayload(base, options) {
  const { projectType, capabilities } = findProjectType(options.setupProfile);
  const payload = {
    ...base,
    project_type: projectType,
    capabilities,
    request: { action: "build", ...base.request },
  };

  return capabilities === "advanced" ? { ...payload, plugin: pluginOf(options) } : payload;
}

function buildImprovementPayload(base, { context, improvementType, improveAction, ...plugin }) {
  const assetType = assetTypeOf(context);
  const payload = {
    ...base,
    project_type: "pm4",
    capabilities: improvementType,
    request: {
      action: hasProcessStrategy(context) ? improveAction : IMPROVE_ACTIONS.UPDATE_EXISTING,
      ...base.request,
      // Without an asset, the request is about the whole project.
      asset: assetType === "project" ? null : { type: assetType, id: Number(context.assetId), name: context.assetName },
    },
  };

  return improvementType === "advanced" ? { ...payload, plugin: pluginOf(plugin) } : payload;
}

export default function buildRequestPayload({ context, isCreateProjectMode, ...options }) {
  const asset = context || {};
  const base = {
    scenario: "request",
    pm_base_url: options.origin,
    project: projectOf(asset),
    request: { text: options.userRequest, attachments: options.attachmentNames },
  };

  return isCreateProjectMode
    ? buildNewProjectPayload(base, options)
    : buildImprovementPayload(base, { ...options, context: asset });
}


/**
 * Fields of the AI Studio MCP request for POST mcp-studio/prompts/render.
 *
 * Creating a project asks for the workspace setup (`variant`, plus the plugin values when the type uses one).
 * Improving an existing asset sends the improvement type instead.
 */
import { variantForProfile } from "./promptsApi";
import { projectTypeUsesPlugin } from "./projectTypes";
import { stripUrlUserInfo } from "./repoUrl";

export default function buildRequestPayload({
  origin,
  context,
  userRequest,
  attachmentNames,
  processStrategy,
  isCreateProjectMode,
  improvementType,
  setupProfile,
  pluginName,
  repoUrl,
  branch,
}) {
  const asset = context || {};
  const payload = {
    scenario: "request",
    pm_base_url: origin,
    asset_type: String(asset.assetType || "").toLowerCase(),
    asset_id: asset.assetId,
    asset_name: asset.assetName,
    designer_project_id: asset.designerProjectId,
    designer_project_title: asset.designerProjectTitle || (isCreateProjectMode ? asset.assetName : ""),
    user_request: userRequest,
    attachment_names: attachmentNames,
    process_strategy: processStrategy,
  };

  if (!isCreateProjectMode) {
    return { ...payload, improvement_type: improvementType };
  }

  payload.variant = variantForProfile(setupProfile);
  if (!projectTypeUsesPlugin(setupProfile)) {
    return payload;
  }

  return {
    ...payload,
    plugin_name: pluginName,
    repo_url: stripUrlUserInfo(repoUrl),
    branch: branch.trim(),
    plugin_mode: "create",
  };
}

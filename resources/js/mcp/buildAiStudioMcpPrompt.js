import {
  MCP_ENDPOINT_PATHS,
  MCP_STUDIO_PATH,
  MCP_STUDIO_SERVER_NAME,
} from "../admin/plugins/mcpSetupPrompt";

const cleanLine = (value) => String(value ?? "").replace(/\s+/g, " ").trim();

const escapeUserBlock = (value) => String(value ?? "").trim();

export const PROCESS_STRATEGY = {
  CREATE_INDEPENDENT: "create_independent",
  UPDATE_EXISTING: "update_existing",
};

const PROCESS_STRATEGY_LABELS = {
  [PROCESS_STRATEGY.CREATE_INDEPENDENT]: "Create Independent Process",
  [PROCESS_STRATEGY.UPDATE_EXISTING]: "Update Existing Process",
};

/**
 * @param {object} options
 * @param {string} options.origin
 * @param {string} options.assetType
 * @param {string|number} options.assetId
 * @param {string} options.assetName
 * @param {string} [options.designerProjectTitle]
 * @param {string|number} [options.designerProjectId]
 * @param {string} [options.userRequest]
 * @param {string[]} [options.attachmentNames]
 * @param {string} [options.processStrategy]
 * @param {string} [options.setupProfile] pm4-classic | pm4 | migration (new projects)
 * @returns {string}
 */
export function buildAiStudioMcpPrompt({
  origin,
  assetType,
  assetId,
  assetName,
  designerProjectTitle = "",
  designerProjectId = "",
  userRequest = "",
  attachmentNames = [],
  processStrategy = PROCESS_STRATEGY.CREATE_INDEPENDENT,
  setupProfile = "",
}) {
  const base = String(origin ?? "").replace(/\/+$/, "");
  const studioUrl = `${base}${MCP_STUDIO_PATH}`;
  const projectId = String(designerProjectId ?? "").replace(/\D/g, "");
  const projectTitle = cleanLine(designerProjectTitle);
  const attachments = (attachmentNames || []).map((name) => cleanLine(name)).filter(Boolean);
  const attachmentLine = attachments.length ? attachments.join(", ") : "None";
  const strategyLabel = PROCESS_STRATEGY_LABELS[processStrategy]
    || PROCESS_STRATEGY_LABELS[PROCESS_STRATEGY.CREATE_INDEPENDENT];
  const requestBlock = escapeUserBlock(userRequest) || "(none)";

  const header = [
    "AI STUDIO MCP",
    "",
    `Asset type: ${cleanLine(assetType)}`,
    `Asset ID: ${assetId}`,
    `Asset name: ${cleanLine(assetName)}`,
    `Designer project: ${projectTitle || "(none)"}`,
    ...(projectId ? [`Designer project ID: ${projectId}`] : []),
    "",
    "USER REQUEST",
    requestBlock,
    "",
    "ATTACHMENTS",
    attachmentLine,
    "",
    "PROCESS STRATEGY",
    strategyLabel,
    "",
    ...(cleanLine(setupProfile)
      ? ["AGENT SETUP TYPE", cleanLine(setupProfile), ""]
      : []),
  ];

  const mcpGuidance = [
    "Use the configured ProcessMaker MCP Studio connection to perform the requested work.",
    "",
    "MCP Studio (connect with OAuth in your IDE):",
    `  ${studioUrl}`,
    `  Server name: ${MCP_STUDIO_SERVER_NAME}`,
    "",
    "Before other ProcessMaker MCP tools:",
    "- Call get-project-context (mcp-studio) and get-mcp-guidance.",
    "- Honor PROCESS STRATEGY above when changing processes.",
    "- File names in ATTACHMENTS must be re-attached in this agent session; ProcessMaker only copied their names.",
    "",
    "Other MCP endpoints (OAuth in IDE; no token in chat):",
    ...MCP_ENDPOINT_PATHS.filter((path) => path !== MCP_STUDIO_PATH).map((path) => `  - ${base}${path}`),
    "",
    "Rules:",
    "- Do not invent MCP tool names; use tools from connected servers.",
    "- Never ask me to paste a git token or API token in this chat.",
  ];

  return [...header, ...mcpGuidance].join("\n");
}
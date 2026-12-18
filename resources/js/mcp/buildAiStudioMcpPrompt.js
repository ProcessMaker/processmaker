const cleanLine = (value) => String(value ?? "").replace(/\s+/g, " ").trim();

export const PROCESS_STRATEGY = {
  CREATE_INDEPENDENT: "create_independent",
  UPDATE_EXISTING: "update_existing",
};

const PROCESS_STRATEGY_LABELS = {
  [PROCESS_STRATEGY.CREATE_INDEPENDENT]: "Create Independent Process",
  [PROCESS_STRATEGY.UPDATE_EXISTING]: "Update Existing Process",
};

/**
 * @param {string[]} attachmentNames
 * @returns {string[]} Empty when there are no attachments, otherwise a single line
 */
export function buildAttachmentLines(attachmentNames = []) {
  const attachments = (attachmentNames || []).map((name) => cleanLine(name)).filter(Boolean);

  return attachments.length
    ? [`Attachments (attach them again in this session): ${attachments.join(", ")}`]
    : [];
}

/**
 * Asset context and user request appended after the setup prompt rendered by mcp-studio.
 * @param {object} options
 * @param {string} options.assetType
 * @param {string|number} options.assetId
 * @param {string} options.assetName
 * @param {string} [options.userRequest]
 * @param {string[]} [options.attachmentNames]
 * @param {string} [options.processStrategy] Only for processes; omitted for screens and scripts
 * @returns {string}
 */
export function buildAssetRequestBlock({
  assetType,
  assetId,
  assetName,
  userRequest = "",
  attachmentNames = [],
  processStrategy = "",
}) {
  const strategyLabel = PROCESS_STRATEGY_LABELS[processStrategy] || "";

  return [
    `Asset type: ${cleanLine(assetType)}`,
    `Asset ID: ${assetId}`,
    `Asset name: ${cleanLine(assetName)}`,
    ...(strategyLabel ? [`Process strategy: ${strategyLabel}`] : []),
    ...buildAttachmentLines(attachmentNames),
    "",
    String(userRequest ?? "").trim(),
  ].join("\n");
}

import { extractRepoName, stripUrlUserInfo } from "./repoUrl";

/**
 * Validation and labels of the AI Development dialog for designer assets.
 */

export const CAPABILITY_STANDARD = "standard";
export const CAPABILITY_ADVANCED = "advanced";

export const CAPABILITIES = [
  {
    value: CAPABILITY_STANDARD,
    label: "Standard",
    description: "No plugin development.",
  },
  {
    value: CAPABILITY_ADVANCED,
    label: "Advanced",
    description: "Includes plugin development.",
  },
];

export const PLUGIN_NAME_PATTERN = /^[A-Za-z0-9._-]+$/;
export const IMPROVEMENT_REQUEST_MAX = 10000;
export const IMPROVEMENT_REQUIRED = "Describe what you would like to improve.";
export const BUILD_REQUIRED = "Describe what you would like to build.";
export const IMPROVEMENT_TOO_LONG = "The request must be {{max}} characters or fewer.";
export const IMPROVEMENT_FILE_COUNT = 20;
export const IMPROVEMENT_FILE_COUNT_ERROR = "You can attach at most {{max}} files.";
export const PLUGIN_NAME_INVALID = "Only letters, numbers, dots, dashes and underscores are allowed.";
export const PLUGIN_REPO_MISMATCH = "Plugin name must match the repository name.";

const text = (value) => String(value ?? "").trim();

export function usesPlugin(capability) {
  return capability === CAPABILITY_ADVANCED;
}

export function slugifyPluginName(title) {
  return String(title ?? "")
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .toLowerCase()
    .replace(/[^a-z0-9._-]+/g, "-")
    .replace(/^-+|-+$/g, "");
}

export function requestError(request, { required = IMPROVEMENT_REQUIRED } = {}) {
  const value = text(request);
  if (!value) {
    return required;
  }
  if ([...value].length > IMPROVEMENT_REQUEST_MAX) {
    return IMPROVEMENT_TOO_LONG;
  }
  return null;
}

export function pluginNameError(name) {
  const value = text(name);
  if (!value) {
    return null;
  }
  return PLUGIN_NAME_PATTERN.test(value) ? null : PLUGIN_NAME_INVALID;
}

export function pluginRepoError(repositoryUrl, pluginName) {
  const url = text(repositoryUrl);
  const name = text(pluginName);
  if (!url || !name) {
    return null;
  }
  const repoName = extractRepoName(stripUrlUserInfo(url));
  return repoName && repoName !== name ? PLUGIN_REPO_MISMATCH : null;
}

export function fileIcon(name) {
  return /\.(png|jpe?g|gif|webp|svg)$/i.test(name) ? "far fa-file-image" : "far fa-file-alt";
}

export function draftStorageKey(context) {
  const type = String(context?.assetType || "asset").toLowerCase();
  const id = context?.assetId;
  return id ? `ai-studio-mcp:${type}:${id}` : "";
}

export function readDraft(context, storage = typeof sessionStorage !== "undefined" ? sessionStorage : null) {
  const key = draftStorageKey(context);
  if (!key || !storage) {
    return null;
  }
  try {
    const parsed = JSON.parse(storage.getItem(key) || "null");
    return parsed && typeof parsed === "object" ? parsed : null;
  } catch (error) {
    return null;
  }
}

export function writeDraft(context, draft, storage = typeof sessionStorage !== "undefined" ? sessionStorage : null) {
  const key = draftStorageKey(context);
  if (!key || !storage) {
    return;
  }
  storage.setItem(key, JSON.stringify(draft));
}

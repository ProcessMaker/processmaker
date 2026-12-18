/** @typedef {(api: import('./aiStudioMcpRegistry').AiStudioMcpUiApi) => void} AiStudioMcpBootstrap */

/** @typedef {{ registerBootstrap: (fn: AiStudioMcpBootstrap) => void, isAvailable: () => boolean }} AiStudioMcpUiApi */

/** @type {AiStudioMcpBootstrap[]} */
const bootstraps = [];

/**
 * MCP Studio plugin (or tests) can register extra UI before listings mount.
 *
 * @param {AiStudioMcpBootstrap} fn
 */
export function registerAiStudioMcpUiBootstrap(fn) {
  if (typeof fn === "function") {
    bootstraps.push(fn);
  }
}

export function isMcpStudioAvailable() {
  if (window.temporal?.mcpStudioAvailable === true) {
    return true;
  }
  if (window.ProcessMaker?.aiStudioMcp?.available === true) {
    return true;
  }
  return false;
}

export function isPm3ToPm4MigrationEnabled() {
  return window.temporal?.pm3ToPm4MigrationEnabled === true;
}

/**
 * Attach registry helpers to ProcessMaker for plugin scripts loaded via GlobalScripts.
 *
 * @param {typeof window.ProcessMaker} processMaker
 */
export function installAiStudioMcpUi(processMaker) {
  if (!processMaker) {
    return;
  }
  processMaker.aiStudioMcp = processMaker.aiStudioMcp || {};
  processMaker.aiStudioMcp.available = isMcpStudioAvailable();
  processMaker.registerAiStudioMcpUiBootstrap = registerAiStudioMcpUiBootstrap;
  processMaker.isMcpStudioAvailable = isMcpStudioAvailable;
}

export function runAiStudioMcpUiBootstraps() {
  const api = {
    registerBootstrap: registerAiStudioMcpUiBootstrap,
    isAvailable: isMcpStudioAvailable,
  };
  bootstraps.forEach((fn) => {
    try {
      fn(api);
    } catch (error) {
      // eslint-disable-next-line no-console
      console.error("AI Studio MCP bootstrap failed", error);
    }
  });
}
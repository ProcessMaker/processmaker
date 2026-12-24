/** @typedef {(api: import('./aiStudioMcpRegistry').AiStudioMcpUiApi) => void} AiStudioMcpBootstrap */

/** @typedef {{ registerBootstrap: (fn: AiStudioMcpBootstrap) => void, isAvailable: () => boolean }} AiStudioMcpUiApi */

/** @type {AiStudioMcpBootstrap[]} */
const bootstraps = [];

let hasRunBootstraps = false;

function runBootstrap(fn) {
  try {
    fn({
      registerBootstrap: registerAiStudioMcpUiBootstrap,
      isAvailable: isMcpStudioAvailable,
    });
  } catch (error) {
    // eslint-disable-next-line no-console
    console.error("AI Studio MCP bootstrap failed", error);
  }
}

/**
 * MCP Studio plugin (or tests) can register extra UI. Callbacks registered after the
 * initial bootstrap pass (e.g. deferred GlobalScripts plugins) run immediately.
 *
 * @param {AiStudioMcpBootstrap} fn
 */
export function registerAiStudioMcpUiBootstrap(fn) {
  if (typeof fn !== "function") {
    return;
  }
  if (hasRunBootstraps) {
    runBootstrap(fn);
    return;
  }
  bootstraps.push(fn);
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
  hasRunBootstraps = true;
  bootstraps.splice(0).forEach(runBootstrap);
}
/**
 * Repository URL helpers. Pure functions, no Vue or DOM access.
 */

// URLs never contain whitespace, so drop all of it.
const clean = (value) => String(value ?? "").replace(/\s+/g, "");

/**
 * Drops HTTP userinfo (https://user:secret@host/..., https://token@host/...) from a URL.
 * Same two passes as PluginManager::redactHttpUserInfoFromString() in core: a pasted clone URL
 * with credentials must never reach the prompt, the clipboard or the agent transcript.
 */
export function stripUrlUserInfo(value) {
  return clean(value)
    .replace(/:\/\/[^/\s:@]+:[^/\s@]+@/g, "://")
    .replace(/:\/\/[^/\s@]+@/g, "://");
}

/**
 * Same rule as PluginManager::extractRepoName() in core: core installs the plugin as
 * storage/plugins/{repoName} and runs `{repoName}:install`, so the plugin folder created
 * from package-skeleton must carry exactly this name.
 */
export function extractRepoName(repoUrl) {
  const url = clean(repoUrl).replace(/(\.git|\/)$/, "");
  const match = url.match(/\/([^/]+)$/);
  return match ? match[1] : "";
}

/**
 * The host of a git remote: https://host/org/repo, ssh://git@host/org/repo or git@host:org/repo.
 * Userinfo is dropped first, so a pasted token is never read as part of the host.
 * Returns "" when the value is not a remote address.
 */
export function gitHostOf(repoUrl) {
  const url = stripUrlUserInfo(repoUrl);
  const scp = clean(repoUrl).match(/^[^@/\s:]+@([^:/\s]+):(?!\/\/)/);
  const host = scp ? scp[1] : (url.match(/^(?:https?|ssh|git):\/\/([^/:\s]+)/i) || [])[1];

  return host ? host.toLowerCase() : "";
}

/**
 * Which git platform hosts the repository: "github", "gitlab", "bitbucket", "azure" or "unknown".
 * It decides which CLI signs the user in (gh, glab, Git Credential Manager) and what the modal says.
 * Self-managed hosts are recognised by their first label (github.acme.com, gitlab.acme.com).
 */
export function gitPlatformOf(repoUrl) {
  const host = gitHostOf(repoUrl);
  if (!host) {
    return "unknown";
  }
  if (host === "dev.azure.com" || host.endsWith(".visualstudio.com")) {
    return "azure";
  }
  if (host === "bitbucket.org") {
    return "bitbucket";
  }
  const first = host.split(".")[0];
  if (first === "github") {
    return "github";
  }
  if (first === "gitlab") {
    return "gitlab";
  }

  return "unknown";
}

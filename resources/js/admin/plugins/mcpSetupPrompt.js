/**
 * Builds the "Coding Agent Setup" prompt shown in the Create Plugin dialog.
 *
 * Pure functions, no Vue or DOM access, so the logic can be checked on its own.
 *
 * The prompt must never contain secrets: the Git token typed in the dialog is only used by
 * ProcessMaker to clone private repositories and is deliberately not an input here, and any
 * credentials embedded in the repository URL are stripped before it is used.
 */

/** MCP Studio serves the project instructions and the skills, so it is connected before anything else. */
export const MCP_STUDIO_PATH = "/mcp/mcp-studio";
export const MCP_STUDIO_SERVER_NAME = "processmaker-mcp-studio";

export const MCP_ENDPOINT_PATHS = [
  MCP_STUDIO_PATH,
  "/mcp/processes",
  "/mcp/screens",
  "/mcp/data-connectors",
  "/mcp/flow-genies",
];

export const MCP_PROFILE_VALUES = ["pm4", "migration"];

// Values are typed by the user and end up inside a prompt, so drop all whitespace
// (URLs, branches and usernames never contain any) to keep each value on one line.
const clean = (value) => String(value ?? "").replace(/\s+/g, "");

// Project titles do contain spaces: keep them, but still hold the value on one line.
const cleanLine = (value) => String(value ?? "").replace(/\s+/g, " ").trim();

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

/** True for an https URL that has a path (https://host/org/repo), the only kind core installs. */
export function isUsableRepoUrl(repoUrl) {
  try {
    const parsed = new URL(clean(repoUrl));
    return parsed.protocol === "https:" && parsed.pathname.replace(/\/+$/, "") !== "";
  } catch (e) {
    return false;
  }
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

/**
 * @param {object} options
 * @param {string} options.origin   ProcessMaker instance URL (window.location.origin)
 * @param {string} [options.repoUrl]
 * @param {string} [options.branch]
 * @param {string} [options.pluginMode] "create" (default): scaffold into an empty repository; "existing": clone one that already has the plugin
 * @param {string} [options.profile] "pm4" or "migration"
 * @param {string} [options.pluginName] Used for PLUGIN_NAME while repoUrl is empty or unusable
 * @param {number|string} [options.designerProjectId] Designer Project id (skill pm4-project)
 * @param {string} [options.designerProjectTitle] Designer Project title (skill pm4-project)
 * @returns {string}
 */
export function buildMcpSetupPrompt({
  origin,
  repoUrl = "",
  branch = "",
  pluginMode = "create",
  profile = "pm4",
  pluginName = "",
  designerProjectId = "",
  designerProjectTitle = "",
}) {
  const base = clean(origin).replace(/\/+$/, "");
  const url = stripUrlUserInfo(repoUrl);
  const repoName = isUsableRepoUrl(url) ? extractRepoName(url) : "";
  const existing = pluginMode === "existing";
  // The CLI that signs the user in depends on the host; an unknown one is asked, never guessed.
  const platform = gitPlatformOf(url);

  const projectId = String(designerProjectId ?? "").replace(/\D/g, "");
  const projectTitle = cleanLine(designerProjectTitle);
  // Both lines go together: an empty id (the project is not saved yet) is resolved from the title.
  const projectValues = projectId || projectTitle
    ? [
      ["PM_DESIGNER_PROJECT_ID", projectId],
      ["PM_DESIGNER_PROJECT_TITLE", projectTitle],
    ]
    : [];
  const projectRule = projectValues.length
    ? [
      "All design-time assets created in this session belong to this Designer Project.",
      "Load pm4-project and link every new asset using the project id (resolve from title via API when the id is empty).",
      "",
    ]
    : [];

  const values = [
    ["PM_BASE_URL", base],
    ["PLUGIN_REPO", url || "<ask me for the repository URL>"],
    ["PLUGIN_NAME", repoName || clean(pluginName) || "<repository name>"],
    ["PLUGIN_BRANCH", clean(branch) || "main"],
    ["GIT_PLATFORM", platform === "unknown" ? "<ask me which git provider hosts it>" : platform],
    ["PLUGIN_MODE", existing ? "existing" : "create"],
    ["PROFILE", MCP_PROFILE_VALUES.includes(profile) ? profile : "pm4"],
    ...projectValues,
  ];
  const width = Math.max(...values.map(([name]) => name.length));

  const studioUrl = `${base}${MCP_STUDIO_PATH}`;

  return [
    "Set up a ProcessMaker plugin workspace for this instance.",
    "",
    "Values (PLUGIN_NAME must equal the repository name):",
    ...values.map(([name, value]) => `  ${name.padEnd(width)} = ${value}`.trimEnd()),
    "",
    ...projectRule,
    "This prompt is safe to run again: skip every step that is already done.",
    "",
    "Step 1. Before anything else, check `git --version` and `node -v` (Node >= 22; 24 is recommended).",
    "Also check the git CLI for GIT_PLATFORM: gh for github, glab for gitlab, Git Credential Manager for bitbucket",
    "or azure.",
    "If one is missing, show me the install command for my OS and wait for my confirmation before running it.",
    "",
    "Step 2. Skills and project instructions come from the MCP Studio server, so connect it first:",
    `  ${studioUrl}`,
    "If your tools do not include `get-skill-install-plan`, it is not connected yet. Then:",
    `  a. Add it as a remote HTTP MCP server named ${MCP_STUDIO_SERVER_NAME}.`,
    `     Claude Code: \`claude mcp add --transport http ${MCP_STUDIO_SERVER_NAME} ${studioUrl}\``,
    "     Cursor, VS Code, OpenCode: write the matching project config file (.cursor/mcp.json, .vscode/mcp.json,",
    "     opencode.json).",
    `     Codex: \`codex mcp add ${MCP_STUDIO_SERVER_NAME} --url ${studioUrl}\`, then`,
    `     \`codex mcp login ${MCP_STUDIO_SERVER_NAME}\`.`,
    "  b. Tell me to authorize it with OAuth (no token is needed) and to restart or reload this agent in this same",
    "     folder. Then ask me to paste this prompt again, and stop.",
    "",
    "Step 3. Install the setup skill through MCP. Call `get-skill-install-plan` with skills [\"pm4-plugin-setup\"] and my",
    "platform (for example darwin-arm64 or linux-amd64). For every file in the plan, write its `content`, or download its",
    "`download_url` with a plain HTTP GET and no Authorization header, to `<target>/<path>` (target is",
    ".agents/skills/pm4-plugin-setup). Check each sha256, set the executable bit when `executable` is true, and record",
    "the `lock_entry` in pm-skills-lock.json ({\"version\": 1, \"skills\": [lock entries]}). Then follow",
    ".agents/skills/pm4-plugin-setup/SKILL.md with the values above.",
    "",
    "The skill checks PHP and Composer, scaffolds the plugin from package-skeleton, builds it,",
    "commits it (including the public/ folder) and pushes it to PLUGIN_REPO with my local git credentials.",
    "",
    "Other MCP endpoints (authorize them with OAuth in my IDE; no token is needed):",
    ...MCP_ENDPOINT_PATHS.filter((path) => path !== MCP_STUDIO_PATH).map((path) => `  - ${base}${path}`),
    "",
    "Rules:",
    "- Never ask me to paste a git token or an API token in this chat.",
    "  Tell me to add my ProcessMaker API token to .env as PM_SYNC_TOKEN myself.",
    "- Clone and push with my local git credentials. If git asks for authentication, follow the git-auth reference of",
    "  the pm4-plugin-setup skill: show me the sign-in command for GIT_PLATFORM (gh auth login --web, glab auth login --web,",
    "  Git Credential Manager, or SSH) to run in my own terminal, wait for me, then retry. Never run an interactive login",
    "  yourself, and never put a credential in a URL, a file or this chat.",
    "- PLUGIN_MODE create: scaffold the plugin into the empty repository. PLUGIN_MODE existing: clone the repository",
    "  and continue from the code it already has.",
    "- Call get-project-context (mcp-studio) and get-mcp-guidance before other ProcessMaker MCP tools,",
    "  then install only the skills that match the task.",
    "- Never delete skills that are not listed in pm-skills-lock.json.",
    "- Do not invent MCP tool names; discover them from the connected servers.",
    ...(existing
      ? [
        "- When you are done, summarize what passed and tell me to open Admin > Plugins and use the Update action",
        "  of PLUGIN_NAME.",
      ]
      : [
        "- When you are done, summarize what passed and tell me to open Admin > Plugins, click Plugin,",
        "  enter PLUGIN_REPO and PLUGIN_BRANCH (plus a read-only username and token if the repository is private),",
        "  and click Save.",
      ]),
  ].join("\n");
}

import { buildMcpSetupPrompt } from "../../../../resources/js/admin/plugins/mcpSetupPrompt";
import baseline from "./mcpSetupPrompt.baseline.json";

const origin = "https://pm4.test";
const lineFor = (prompt, name) => prompt.split("\n").find((line) => line.trim().startsWith(`${name} `));
const valueOf = (prompt, name) => lineFor(prompt, name)?.split(" = ")[1];

describe("buildMcpSetupPrompt", () => {
  it.each(baseline)("keeps the output unchanged without the new inputs (%#)", ({ input, output }) => {
    expect(buildMcpSetupPrompt(input)).toBe(output);
    expect(buildMcpSetupPrompt({
      ...input, pluginName: "", designerProjectId: null, designerProjectTitle: "  ",
    })).toBe(output);
  });

  it("never includes credentials from the repository URL", () => {
    const prompt = buildMcpSetupPrompt({ origin, repoUrl: "https://user:secret@github.com/org/x.git" });
    expect(prompt).not.toContain("secret");
    expect(valueOf(prompt, "PLUGIN_REPO")).toBe("https://github.com/org/x.git");
  });

  it("prefers the repository name over pluginName when the URL is usable", () => {
    const prompt = buildMcpSetupPrompt({ origin, pluginName: "other", repoUrl: "https://github.com/org/x.git" });
    expect(valueOf(prompt, "PLUGIN_NAME")).toBe("x");
  });

  it("uses pluginName when the URL is empty or unusable", () => {
    expect(valueOf(buildMcpSetupPrompt({ origin, pluginName: "customer-portal" }), "PLUGIN_NAME")).toBe("customer-portal");
    expect(valueOf(buildMcpSetupPrompt({ origin, pluginName: "p", repoUrl: "nope" }), "PLUGIN_NAME")).toBe("p");
  });

  it("keeps spaces in the title and collapses line breaks", () => {
    const prompt = buildMcpSetupPrompt({ origin, designerProjectTitle: "  Customer \n  portal " });
    expect(valueOf(prompt, "PM_DESIGNER_PROJECT_TITLE")).toBe("Customer portal");
    expect(lineFor(prompt, "PM_DESIGNER_PROJECT_ID").trim()).toBe("PM_DESIGNER_PROJECT_ID    =");
    expect(prompt).toContain("Load pm4-project");
  });

  it("adds the project id, digits only", () => {
    const prompt = buildMcpSetupPrompt({ origin, designerProjectId: "42\nabc", designerProjectTitle: "A" });
    expect(valueOf(prompt, "PM_DESIGNER_PROJECT_ID")).toBe("42");
    expect(valueOf(buildMcpSetupPrompt({ origin, designerProjectId: 7 }), "PM_DESIGNER_PROJECT_ID")).toBe("7");
  });

  it("builds a platform-only prompt without skeleton, GitHub, or plugin install steps", () => {
    const prompt = buildMcpSetupPrompt({
      origin,
      withPlugin: false,
      pluginName: "billing",
      designerProjectTitle: "Billing",
      designerProjectId: 9,
      // Must be ignored when withPlugin is false.
      repoUrl: "https://github.com/org/billing.git",
      branch: "main",
      username: "bot",
    });
    expect(prompt).toContain("platform-only");
    expect(prompt).toContain("no package-skeleton");
    expect(prompt).toMatch(/Do NOT run composer create-project/i);
    expect(prompt).toMatch(/Do not install\s+pm4-plugin-setup/i);
    expect(prompt).not.toContain('skills ["pm4-plugin-setup"]');
    expect(prompt).not.toContain("scaffolds the plugin from package-skeleton");
    expect(lineFor(prompt, "PLUGIN_REPO")).toBeUndefined();
    expect(lineFor(prompt, "PLUGIN_NAME")).toBeUndefined();
    expect(lineFor(prompt, "WORKSPACE_NAME")).toBeUndefined();
    expect(prompt).not.toContain("github.com");
    expect(prompt).toMatch(/Do not tell me to open Admin > Plugins/i);
    expect(prompt).not.toContain("enter PLUGIN_REPO and PLUGIN_BRANCH");
    expect(valueOf(prompt, "PROFILE")).toBe("pm4-classic");
    expect(valueOf(prompt, "PM_DESIGNER_PROJECT_ID")).toBe("9");
    expect(prompt).toContain("standard Screen Builder controls");
    expect(prompt).toContain("pm4-classic-project");
    expect(prompt).toContain("plain HTTP GET and no Authorization header");
    expect(prompt).toContain('{"version": 1, "skills": [lock entries]}');
    expect(prompt).toContain("resolve the id from");
  });

  it("tells the agent to resolve an empty designer project id from the title", () => {
    const prompt = buildMcpSetupPrompt({
      origin,
      withPlugin: false,
      designerProjectTitle: "Billing",
    });
    expect(lineFor(prompt, "PM_DESIGNER_PROJECT_ID").trim()).toBe("PM_DESIGNER_PROJECT_ID    =");
    expect(valueOf(prompt, "PM_DESIGNER_PROJECT_TITLE")).toBe("Billing");
    expect(prompt).toContain("resolve from title via API when the id is empty");
    expect(prompt).toContain("resolve the id from");
    expect(prompt).toContain("when the id line is empty");
  });

  it("treats profile pm4-classic as platform-only when withPlugin is omitted", () => {
    const prompt = buildMcpSetupPrompt({ origin, profile: "pm4-classic", pluginName: "x" });
    expect(lineFor(prompt, "PLUGIN_REPO")).toBeUndefined();
    expect(valueOf(prompt, "PROFILE")).toBe("pm4-classic");
  });
});

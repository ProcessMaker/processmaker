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
});

describe("buildMcpSetupPrompt git authentication", () => {
  it.each([
    ["https://github.com/org/x.git", "github"],
    ["https://gitlab.acme.com/group/x.git", "gitlab"],
    ["https://bitbucket.org/org/x.git", "bitbucket"],
    ["https://dev.azure.com/org/project/_git/x", "azure"],
  ])("derives GIT_PLATFORM from %s", (repoUrl, platform) => {
    expect(valueOf(buildMcpSetupPrompt({ origin, repoUrl }), "GIT_PLATFORM")).toBe(platform);
  });

  it("asks for the git provider when the host is not recognised or there is no repository", () => {
    ["https://git.acme.com/org/x.git", ""].forEach((repoUrl) => {
      expect(valueOf(buildMcpSetupPrompt({ origin, repoUrl }), "GIT_PLATFORM"))
        .toBe("<ask me which git provider hosts it>");
    });
  });

  it("reads the platform without the credentials in the URL", () => {
    const prompt = buildMcpSetupPrompt({ origin, repoUrl: "https://user:ghp_secret@github.com/org/x.git" });
    expect(valueOf(prompt, "GIT_PLATFORM")).toBe("github");
    expect(prompt).not.toContain("ghp_secret");
  });

  it("no longer carries a git username", () => {
    const prompt = buildMcpSetupPrompt({ origin, repoUrl: "https://github.com/org/x.git", username: "zz-git-user" });
    expect(prompt).not.toContain("GIT_USERNAME");
    expect(prompt).not.toContain("zz-git-user");
  });

  it("requires the git CLI of the host and signing in with local credentials, never a token", () => {
    const prompt = buildMcpSetupPrompt({ origin, repoUrl: "https://github.com/org/x.git" });
    expect(prompt).toContain("Also check the git CLI for GIT_PLATFORM");
    expect(prompt).toContain("Clone and push with my local git credentials.");
    expect(prompt).toContain("to run in my own terminal");
    expect(prompt).toContain("Never run an interactive login");
    expect(prompt).toContain("never put a credential in a URL");
    expect(prompt).toContain("Never ask me to paste a git token");
  });

  it("defaults to create and warns that a private repository needs a token in Admin > Plugins", () => {
    const prompt = buildMcpSetupPrompt({ origin, repoUrl: "https://github.com/org/x.git" });
    expect(valueOf(prompt, "PLUGIN_MODE")).toBe("create");
    expect(prompt).toContain("(plus a read-only username and token if the repository is private)");
  });

  it("clones an existing repository and ends with the Update action", () => {
    const prompt = buildMcpSetupPrompt({ origin, repoUrl: "https://github.com/org/x.git", pluginMode: "existing" });
    expect(valueOf(prompt, "PLUGIN_MODE")).toBe("existing");
    expect(prompt).toContain("use the Update action");
    expect(prompt).not.toContain("click Plugin");
  });
});

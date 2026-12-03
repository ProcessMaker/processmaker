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

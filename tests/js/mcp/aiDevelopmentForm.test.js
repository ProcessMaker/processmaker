import {
  BUILD_REQUIRED,
  CAPABILITY_ADVANCED,
  IMPROVEMENT_REQUIRED,
  IMPROVEMENT_TOO_LONG,
  PLUGIN_NAME_INVALID,
  PLUGIN_REPO_MISMATCH,
  draftStorageKey,
  pluginNameError,
  pluginRepoError,
  readDraft,
  requestError,
  slugifyPluginName,
  usesPlugin,
  writeDraft,
} from "../../../resources/js/mcp/aiDevelopmentForm";

describe("requestError", () => {
  it("requires an improvement request before a prompt can be copied", () => {
    expect(requestError("")).toBe(IMPROVEMENT_REQUIRED);
    expect(requestError("  Change screen to dark mode.  ")).toBeNull();
  });

  it("uses the build message in create-project mode", () => {
    expect(requestError("", { required: BUILD_REQUIRED })).toBe(BUILD_REQUIRED);
  });

  it("rejects a request that is too long", () => {
    expect(requestError("a".repeat(10001))).toBe(IMPROVEMENT_TOO_LONG);
  });
});

describe("plugin helpers", () => {
  it("suggests a plugin name from the asset title", () => {
    expect(slugifyPluginName("Book a Flight")).toBe("book-a-flight");
  });

  it("rejects invalid plugin names and repository mismatches", () => {
    expect(pluginNameError("pto plugin")).toBe(PLUGIN_NAME_INVALID);
    expect(pluginRepoError("https://github.com/org/other.git", "pto")).toBe(PLUGIN_REPO_MISMATCH);
    expect(pluginRepoError("https://github.com/org/pto.git", "pto")).toBeNull();
  });

  it("treats advanced as plugin development", () => {
    expect(usesPlugin(CAPABILITY_ADVANCED)).toBe(true);
    expect(usesPlugin("standard")).toBe(false);
  });
});

describe("draft storage", () => {
  it("saves and restores the last choices of an asset", () => {
    const store = {
      data: {},
      getItem(key) {
        return this.data[key] ?? null;
      },
      setItem(key, value) {
        this.data[key] = value;
      },
    };
    const context = { assetType: "Screen", assetId: 7 };

    writeDraft(context, { userRequest: "Dark mode", capability: "advanced" }, store);

    expect(draftStorageKey(context)).toBe("ai-studio-mcp:screen:7");
    expect(readDraft(context, store)).toEqual({ userRequest: "Dark mode", capability: "advanced" });
  });
});

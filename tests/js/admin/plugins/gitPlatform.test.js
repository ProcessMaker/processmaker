import { gitHostOf, gitPlatformOf } from "../../../../resources/js/admin/plugins/mcpSetupPrompt";

describe("gitHostOf", () => {
  it.each([
    ["https://github.com/org/repo.git", "github.com"],
    ["HTTPS://GitLab.com/org/repo", "gitlab.com"],
    ["ssh://git@gitlab.acme.com:2222/org/repo.git", "gitlab.acme.com"],
    ["git@github.com:org/repo.git", "github.com"],
    ["  https://bitbucket.org/org/repo.git  ", "bitbucket.org"],
  ])("reads the host of %s", (url, host) => {
    expect(gitHostOf(url)).toBe(host);
  });

  it.each(["", null, undefined, "not a url", "/var/plugins/my-plugin", "C:\\plugins\\my-plugin"])(
    "returns an empty host for %p",
    (value) => {
      expect(gitHostOf(value)).toBe("");
    },
  );

  it("never reads credentials as the host", () => {
    expect(gitHostOf("https://user:secret@github.com/org/x.git")).toBe("github.com");
    expect(gitHostOf("https://ghp_token123@github.com/org/x.git")).toBe("github.com");
  });
});

describe("gitPlatformOf", () => {
  it.each([
    ["https://github.com/org/repo.git", "github"],
    ["git@github.com:org/repo.git", "github"],
    ["https://github.acme.com/org/repo.git", "github"],
    ["https://gitlab.com/group/sub/repo.git", "gitlab"],
    ["https://gitlab.acme.io/group/repo.git", "gitlab"],
    ["https://bitbucket.org/org/repo.git", "bitbucket"],
    ["https://dev.azure.com/org/project/_git/repo", "azure"],
    ["https://acme.visualstudio.com/project/_git/repo", "azure"],
    ["https://git.acme.com/org/repo.git", "unknown"],
    ["https://notgithub.com/org/repo.git", "unknown"],
    ["", "unknown"],
  ])("classifies %s as %s", (url, platform) => {
    expect(gitPlatformOf(url)).toBe(platform);
  });
});

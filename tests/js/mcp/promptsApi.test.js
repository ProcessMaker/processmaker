import {
  createDebouncedPrompt,
  createPromptLoader,
  promptErrorMessage,
  PROMPTS_RENDER_URL,
  renderPrompt,
  variantForProfile,
} from "../../../resources/js/mcp/promptsApi";

const failure = (status, errors) => ({ response: { status, data: { errors } } });
const answer = (content) => ({ data: { content } });

describe("promptsApi", () => {
  let post;

  beforeEach(() => {
    post = jest.fn().mockResolvedValue(answer("PROMPT"));
    global.window = { ProcessMaker: { apiClient: { post } } };
  });

  afterEach(() => {
    delete global.window;
  });

  it.each([
    ["pm4-classic", "pm4-without-plugin"],
    ["pm4", "pm4-with-plugin"],
    ["migration-classic", "migration-without-plugin"],
    ["migration", "migration-with-plugin"],
  ])("maps the %s project type to %s", (profile, variant) => {
    expect(variantForProfile(profile)).toBe(variant);
  });

  it("has no variant for an unknown project type", () => {
    expect(variantForProfile("other")).toBeUndefined();
  });

  it("returns the content of the endpoint", async () => {
    await expect(renderPrompt({ scenario: "request" })).resolves.toBe("PROMPT");
    expect(post).toHaveBeenCalledWith(PROMPTS_RENDER_URL, { scenario: "request" });
  });

  it("removes credentials from the repository URL before sending it", async () => {
    await renderPrompt({ repo_url: "https://user:secret@github.com/org/x.git" });

    expect(post.mock.calls[0][1].repo_url).toBe("https://github.com/org/x.git");
  });

  it("rejects an answer without content", async () => {
    post.mockResolvedValue({ data: {} });

    await expect(renderPrompt({})).rejects.toThrow("empty");
  });

  it.each([
    [failure(404), "Enable or update PM Studio MCP to use this prompt."],
    [failure(422, { variant: ["Migration is not enabled."] }), "Migration is not enabled."],
    [failure(429), "Too many requests. Wait a minute and try again."],
    [failure(500), "The prompt could not be generated. Try again."],
    [new Error("offline"), "The prompt could not be generated. Try again."],
  ])("explains a failure (%#)", (error, message) => {
    expect(promptErrorMessage(error)).toBe(message);
  });

  it("gives an answer only to the newest request", async () => {
    let resolveFirst;
    post.mockReturnValueOnce(new Promise((resolve) => { resolveFirst = resolve; }));
    const loader = createPromptLoader();

    const first = loader.load({});
    const second = loader.load({});
    resolveFirst(answer("OLD"));

    await expect(first).resolves.toBeNull();
    await expect(second).resolves.toEqual({ content: "PROMPT" });
  });

  describe("createDebouncedPrompt", () => {
    const idle = { content: "", error: "", loading: false };
    const loading = { content: "", error: "", loading: true };

    beforeEach(() => jest.useFakeTimers());
    afterEach(() => jest.useRealTimers());

    it("drops the prompt at once and requests only the last change", async () => {
      const onChange = jest.fn();
      const prompt = createDebouncedPrompt(onChange);

      prompt.request({ branch: "a" });
      jest.advanceTimersByTime(299);
      prompt.request({ branch: "b" });
      expect(onChange).toHaveBeenLastCalledWith(loading);
      expect(post).not.toHaveBeenCalled();

      await jest.advanceTimersByTimeAsync(300);

      expect(post).toHaveBeenCalledTimes(1);
      expect(post.mock.calls[0][1]).toEqual({ branch: "b" });
      expect(onChange).toHaveBeenLastCalledWith({ content: "PROMPT", error: "", loading: false });
    });

    it("sends nothing and keeps no prompt without a payload", async () => {
      const onChange = jest.fn();
      const prompt = createDebouncedPrompt(onChange);

      prompt.request({ branch: "a" });
      prompt.request(null);
      await jest.advanceTimersByTimeAsync(1000);

      expect(post).not.toHaveBeenCalled();
      expect(onChange).toHaveBeenLastCalledWith(idle);
    });

    it("reports a failure and leaves nothing to copy", async () => {
      post.mockRejectedValue(failure(404));
      const onChange = jest.fn();

      createDebouncedPrompt(onChange).request({});
      await jest.advanceTimersByTimeAsync(300);

      expect(onChange).toHaveBeenLastCalledWith({
        content: "",
        error: "Enable or update PM Studio MCP to use this prompt.",
        loading: false,
      });
    });
  });

  it("drops the answer of a cancelled request and reports errors", async () => {
    const loader = createPromptLoader();
    const cancelled = loader.load({});
    loader.cancel();
    await expect(cancelled).resolves.toBeNull();

    post.mockRejectedValue(failure(404));
    await expect(loader.load({})).resolves.toEqual({ error: "Enable or update PM Studio MCP to use this prompt." });
  });
});

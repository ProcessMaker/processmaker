describe("aiStudioMcpRegistry bootstraps", () => {
  let registry;

  beforeEach(() => {
    jest.resetModules();
    registry = require("../../../resources/js/mcp/aiStudioMcpRegistry");
  });

  it("runs bootstraps registered before the initial pass exactly once", () => {
    const fn = jest.fn();
    registry.registerAiStudioMcpUiBootstrap(fn);

    registry.runAiStudioMcpUiBootstraps();
    registry.runAiStudioMcpUiBootstraps();

    expect(fn).toHaveBeenCalledTimes(1);
    expect(fn).toHaveBeenCalledWith(expect.objectContaining({
      registerBootstrap: registry.registerAiStudioMcpUiBootstrap,
      isAvailable: registry.isMcpStudioAvailable,
    }));
  });

  it("runs bootstraps registered after the initial pass immediately", () => {
    registry.runAiStudioMcpUiBootstraps();

    const lateFn = jest.fn();
    registry.registerAiStudioMcpUiBootstrap(lateFn);

    expect(lateFn).toHaveBeenCalledTimes(1);
  });

  it("isolates failing bootstraps", () => {
    const errorSpy = jest.spyOn(console, "error").mockImplementation(() => {});
    const ok = jest.fn();
    registry.registerAiStudioMcpUiBootstrap(() => { throw new Error("boom"); });
    registry.registerAiStudioMcpUiBootstrap(ok);

    registry.runAiStudioMcpUiBootstraps();

    expect(ok).toHaveBeenCalledTimes(1);
    expect(errorSpy).toHaveBeenCalled();
    errorSpy.mockRestore();
  });
});

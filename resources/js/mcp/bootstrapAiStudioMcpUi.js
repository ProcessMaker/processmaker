import { installAiStudioMcpUi, runAiStudioMcpUiBootstraps } from "./aiStudioMcpRegistry";

let bootstrapped = false;

/** Safe to call from multiple webpack entries and from package-projects. */
export function bootstrapAiStudioMcpUi() {
  if (bootstrapped) {
    return;
  }
  bootstrapped = true;
  installAiStudioMcpUi(window.ProcessMaker);
  runAiStudioMcpUiBootstraps();
}

bootstrapAiStudioMcpUi();
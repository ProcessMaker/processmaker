/**
 * Client for the PM Studio MCP prompt templates. The prompt text lives in mcp-studio, never here.
 */
import debounce from "lodash/debounce";
import { stripUrlUserInfo } from "../admin/plugins/mcpSetupPrompt";

export const PROMPTS_RENDER_URL = "mcp-studio/prompts/render";

/** The workspace variant mcp-studio renders for each project type the user can pick. */
const VARIANT_BY_PROFILE = {
  "pm4-classic": "pm4-without-plugin",
  pm4: "pm4-with-plugin",
  migration: "migration-with-plugin",
};

export function variantForProfile(profile) {
  return VARIANT_BY_PROFILE[profile];
}

/**
 * @param {object} payload fields of POST mcp-studio/prompts/render
 * @returns {Promise<string>} the rendered prompt
 */
export async function renderPrompt(payload) {
  const body = { ...payload };
  // Credentials in the repository URL must not leave the browser. The Git token is never a field.
  if (body.repo_url) {
    body.repo_url = stripUrlUserInfo(body.repo_url);
  }

  const { data } = await window.ProcessMaker.apiClient.post(PROMPTS_RENDER_URL, body);
  if (!data?.content) {
    throw new Error("The prompt response is empty.");
  }

  return data.content;
}

/**
 * @param {object} error from renderPrompt()
 * @returns {string} translation key, or the validation message sent by the server
 */
export function promptErrorMessage(error) {
  const status = error?.response?.status;
  if (status === 404) {
    return "Enable or update PM Studio MCP to use this prompt.";
  }
  if (status === 422) {
    const messages = Object.values(error.response.data?.errors || {}).flat();
    if (messages.length) {
      return messages[0];
    }
  }
  if (status === 429) {
    return "Too many requests. Wait a minute and try again.";
  }

  return "The prompt could not be generated. Try again.";
}

/**
 * Loads one prompt at a time for a screen: only the newest request gets an answer.
 *
 * @returns {{ cancel: () => void, load: (payload: object) => Promise<?{content?: string, error?: string}> }}
 *   `load` resolves to null when the request was cancelled or replaced.
 */
export function createPromptLoader() {
  let current = 0;

  return {
    cancel() {
      current += 1;
    },
    async load(payload) {
      current += 1;
      const requestId = current;
      let result;
      try {
        result = { content: await renderPrompt(payload) };
      } catch (error) {
        result = { error: promptErrorMessage(error) };
      }

      return requestId === current ? result : null;
    },
  };
}

/**
 * Prompt of a form that changes while the user types. The previous prompt is dropped on every change,
 * so there is never one to copy that does not match the form.
 *
 * @param {(state: {content: string, error: string, loading: boolean}) => void} onChange
 * @param {number} [delay] milliseconds without changes before the request is sent
 * @returns {{ request: (payload: ?object) => void }} a null payload only drops the current prompt
 */
export function createDebouncedPrompt(onChange, delay = 300) {
  const loader = createPromptLoader();
  const send = debounce(async (payload) => {
    const result = await loader.load(payload);
    if (result) {
      onChange({ content: result.content || "", error: result.error || "", loading: false });
    }
  }, delay);

  return {
    request(payload) {
      loader.cancel();
      send.cancel();
      onChange({ content: "", error: "", loading: Boolean(payload) });
      if (payload) {
        send(payload);
      }
    },
  };
}

/**
 * Copy prompt text to the system clipboard (modal-safe).
 *
 * @param {string} text
 * @param {{ mount?: ParentNode, previewEl?: HTMLTextAreaElement|null }} [options]
 * @returns {Promise<void>}
 */
export function copyPromptToClipboard(text, options = {}) {
  const value = String(text ?? "").trim();
  if (!value) {
    return Promise.reject(new Error("empty"));
  }

  const { mount, previewEl } = options;
  const syncFallback = () => {
    if (previewEl && copyTextFromTextarea(previewEl)) {
      return true;
    }
    return copyTextWithExecCommand(value, mount || document.body);
  };

  if (navigator.clipboard?.writeText && window.isSecureContext) {
    return navigator.clipboard.writeText(value).catch(() => {
      if (syncFallback()) {
        return undefined;
      }
      throw new Error("copy failed");
    });
  }

  return syncFallback() ? Promise.resolve() : Promise.reject(new Error("copy failed"));
}

function copyTextFromTextarea(element) {
  if (!element || typeof document.execCommand !== "function") {
    return false;
  }

  const value = String(element.value ?? "");
  if (!value) {
    return false;
  }

  element.focus();
  element.select();
  element.setSelectionRange(0, value.length);

  try {
    return document.execCommand("copy");
  } catch (error) {
    return false;
  }
}

function copyTextWithExecCommand(text, mount) {
  const value = String(text ?? "");
  if (!value) {
    return false;
  }

  const parent = mount && mount.appendChild ? mount : document.body;

  try {
    const textarea = document.createElement("textarea");
    textarea.value = value;
    textarea.setAttribute("readonly", "");
    textarea.style.cssText = "position:fixed;top:0;left:0;width:2em;height:2em;opacity:0;";
    textarea.setAttribute("aria-hidden", "true");
    parent.appendChild(textarea);
    textarea.focus();
    textarea.select();
    textarea.setSelectionRange(0, value.length);

    const copied = document.execCommand("copy");
    parent.removeChild(textarea);
    return copied;
  } catch (error) {
    return false;
  }
}
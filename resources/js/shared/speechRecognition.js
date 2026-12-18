const LOCALE_MAP = {
  en: "en-US",
  es: "es-ES",
  fr: "fr-FR",
  de: "de-DE",
  pt: "pt-BR",
  it: "it-IT",
  nl: "nl-NL",
};

export function isSpeechRecognitionSupported() {
  if (typeof window === "undefined") {
    return false;
  }
  return Boolean(window.SpeechRecognition || window.webkitSpeechRecognition);
}

export function resolveSpeechRecognitionLang(htmlLang) {
  const raw = (htmlLang || "en").trim().toLowerCase();
  if (raw.includes("-")) {
    return raw;
  }
  return LOCALE_MAP[raw] || "en-US";
}

/**
 * @param {{
 *   lang?: string,
 *   onResult: (payload: { interim: string, final: string }) => void,
 *   onError?: (event: SpeechRecognitionErrorEvent) => void,
 *   onEnd?: () => void,
 * }} options
 * @returns {SpeechRecognition}
 */
export function createSpeechRecognition(options) {
  const Ctor = window.SpeechRecognition || window.webkitSpeechRecognition;
  const recognition = new Ctor();
  recognition.continuous = true;
  recognition.interimResults = true;
  recognition.lang = options.lang
    || resolveSpeechRecognitionLang(document.documentElement.lang);

  recognition.onresult = (event) => {
    let interim = "";
    let final = "";
    for (let index = event.resultIndex; index < event.results.length; index += 1) {
      const chunk = event.results[index][0].transcript;
      if (event.results[index].isFinal) {
        final += chunk;
      } else {
        interim += chunk;
      }
    }
    options.onResult({ interim, final });
  };

  recognition.onerror = (event) => {
    options.onError?.(event);
  };

  recognition.onend = () => {
    options.onEnd?.();
  };

  return recognition;
}
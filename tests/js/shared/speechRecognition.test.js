import { resolveSpeechRecognitionLang } from "../../../resources/js/shared/speechRecognition";

describe("resolveSpeechRecognitionLang", () => {
  it("maps short locale codes", () => {
    expect(resolveSpeechRecognitionLang("en")).toBe("en-US");
    expect(resolveSpeechRecognitionLang("es")).toBe("es-ES");
  });

  it("passes through regional locales", () => {
    expect(resolveSpeechRecognitionLang("pt-BR")).toBe("pt-br");
  });

  it("falls back to en-US for unknown codes", () => {
    expect(resolveSpeechRecognitionLang("xx")).toBe("en-US");
  });
});
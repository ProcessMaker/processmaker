import {
  buildAssetRequestBlock,
  buildAttachmentLines,
  PROCESS_STRATEGY,
} from "../../../resources/js/mcp/buildAiStudioMcpPrompt";

describe("buildAssetRequestBlock", () => {
  const baseInput = {
    assetType: "Process",
    assetId: 123,
    assetName: "Purchase Approval",
    userRequest: "Add manager approval",
    attachmentNames: ["spec.json"],
    processStrategy: PROCESS_STRATEGY.UPDATE_EXISTING,
  };

  it("includes asset context, strategy, attachments and ends with the request", () => {
    expect(buildAssetRequestBlock(baseInput)).toBe([
      "Asset type: Process",
      "Asset ID: 123",
      "Asset name: Purchase Approval",
      "Process strategy: Update Existing Process",
      "Attachments (attach them again in this session): spec.json",
      "",
      "Add manager approval",
    ].join("\n"));
  });

  it("omits strategy and attachments for screens and scripts without files", () => {
    const block = buildAssetRequestBlock({
      ...baseInput,
      assetType: "Screen",
      attachmentNames: [],
      processStrategy: "",
    });

    expect(block).not.toContain("Process strategy");
    expect(block).not.toContain("Attachments");
    expect(block.endsWith("\n\nAdd manager approval")).toBe(true);
  });
});

describe("buildAttachmentLines", () => {
  it("lists cleaned attachment names on a single line", () => {
    expect(buildAttachmentLines(["sow.pdf", "  notes \n v2.docx ", ""])).toEqual([
      "Attachments (attach them again in this session): sow.pdf, notes v2.docx",
    ]);
  });

  it("returns no lines without attachments", () => {
    expect(buildAttachmentLines([])).toEqual([]);
    expect(buildAttachmentLines(null)).toEqual([]);
  });
});

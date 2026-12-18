import AiStudioMcpModal from "./components/AiStudioMcpModal.vue";

const ASSET_TYPE_LABELS = {
  process: "Process",
  screen: "Screen",
  script: "Script",
  project: "Project",
};

export default {
  components: {
    AiStudioMcpModal,
  },
  data() {
    return {
      aiStudioMcpContext: null,
    };
  },
  methods: {
    /**
     * @param {object} row listing row
     * @param {{ assetType?: string, designerProjectTitle?: string, designerProjectId?: string }} options
     */
    onAiStudioMcpSelected(row, options = {}) {
      const rawType = options.assetType || row.asset_type || "process";
      const normalizedKey = String(rawType).toLowerCase().replace(/\s+/g, "_");
      const assetTypeLabel = ASSET_TYPE_LABELS[normalizedKey]
        || String(rawType).replace(/_/g, " ");

      this.aiStudioMcpContext = {
        assetType: assetTypeLabel,
        assetId: row.id,
        assetName: row.name || row.title || "",
        designerProjectTitle: options.designerProjectTitle
          ?? row.project_name
          ?? row.designer_project_title
          ?? row.category?.name
          ?? "",
        designerProjectId: options.designerProjectId
          ?? row.project_id
          ?? row.designer_project_id
          ?? "",
      };
      this.$nextTick(() => {
        this.$refs.aiStudioMcpModal?.show();
      });
    },
  },
};
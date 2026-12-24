<template>
  <div class="ai-studio-mcp-modal-root">
    <b-modal
      v-if="!embedded"
      ref="modal"
      size="lg"
      centered
      hide-footer
      header-close-content="&times;"
      hide-header
      modal-class="ai-studio-mcp-modal"
      body-class="ai-studio-mcp-modal__body"
      data-cy="ai-studio-mcp-modal"
      @hidden="onModalHidden"
    >
      <ai-studio-mcp-panel
        ref="panel"
        v-bind="panelProps"
        @close="hide"
      />
    </b-modal>
    <ai-studio-mcp-panel
      v-else
      ref="panel"
      class="ai-studio-mcp-embedded"
      v-bind="panelProps"
      embedded
    />
  </div>
</template>

<script>
import AiStudioMcpPanel from "./AiStudioMcpPanel.vue";

export default {
  name: "AiStudioMcpModal",
  components: { AiStudioMcpPanel },
  props: {
    embedded: {
      type: Boolean,
      default: false,
    },
    context: {
      type: Object,
      default: null,
    },
    mode: {
      type: String,
      default: "improve",
    },
    wizardDocumentNames: {
      type: Array,
      default: () => [],
    },
  },
  computed: {
    panelProps() {
      return {
        context: this.context,
        mode: this.mode,
        wizardDocumentNames: this.wizardDocumentNames,
      };
    },
  },
  methods: {
    show(options = {}) {
      if (this.embedded) {
        this.$refs.panel?.show(options);
        return;
      }
      const run = () => {
        this.$refs.panel?.show(options);
        this.$refs.modal?.show();
      };
      if (this.$refs.modal) {
        run();
        return;
      }
      this.$nextTick(() => {
        if (this.$refs.modal) {
          run();
        }
      });
    },
    hide() {
      this.$refs.modal?.hide();
    },
    onModalHidden() {
      this.$refs.panel?.resetForm?.();
      this.$emit("close");
    },
  },
};
</script>

<style lang="scss">
.ai-studio-mcp-modal .modal-content {
  border: 1px solid #e8ecf2;
  border-radius: 20px;
  overflow: hidden;
  box-shadow: 0 24px 64px rgba(16, 24, 40, 0.14);
}

.ai-studio-mcp-modal__body {
  padding: 1.85rem 2rem 1.75rem;
  background: linear-gradient(180deg, #fbfcfe 0%, #fff 120px);
}
</style>
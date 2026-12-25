<template>
  <div class="ai-studio-mcp-modal-root">
    <b-modal
      v-if="!embedded"
      ref="modal"
      centered
      hide-footer
      no-close-on-backdrop
      modal-class="ai-studio-mcp-modal"
      header-class="ai-studio-mcp-modal__header"
      body-class="ai-studio-mcp-modal__body"
      content-class="ai-studio-mcp-modal__content"
      data-cy="ai-studio-mcp-modal"
      @hidden="onModalHidden"
    >
      <template #modal-header="{ close }">
        <h5 class="ai-studio-mcp-modal__title">{{ $t("AI Development") }}</h5>
        <button
          type="button"
          class="ai-studio-mcp-modal__close"
          :aria-label="$t('Close')"
          data-cy="ai-studio-mcp-close"
          @click="close()"
        >
          <span aria-hidden="true">&times;</span>
        </button>
      </template>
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

<style>
.ai-studio-mcp-modal .modal-dialog {
  max-width: 540px;
}

.ai-studio-mcp-modal__content {
  border: 0;
  border-radius: 10px;
  overflow: hidden;
  box-shadow: 0 18px 48px rgba(16, 24, 40, 0.18);
}

.ai-studio-mcp-modal__header {
  display: flex;
  align-items: center;
  justify-content: space-between;
  padding: 1rem 1.15rem 0.9rem;
  border-bottom: 1px solid #eceff3;
}

.ai-studio-mcp-modal__title {
  margin: 0;
  font-size: 1.15rem;
  font-weight: 700;
  color: #2f3542;
}

.ai-studio-mcp-modal__close {
  border: 0;
  background: transparent;
  color: #8b93a1;
  font-size: 1.45rem;
  line-height: 1;
  padding: 0 0.15rem;
}

.ai-studio-mcp-modal__body {
  padding: 1rem 1.15rem 1.1rem;
  max-height: calc(100vh - 7rem);
  overflow-y: auto;
}
</style>

<template>
  <div
    class="ai-dev"
    :class="{ 'ai-dev--embedded': embedded }"
    :data-cy="embedded ? 'ai-studio-mcp-embedded' : null"
  >
    <h5 v-if="embedded" class="ai-dev__embedded-title">{{ $t("AI Development") }}</h5>
    <p v-if="assetContext" class="ai-dev__context">
      <span class="ai-dev__context-badge">{{ assetContext.assetType }}</span>
      {{ assetContext.assetName }}
    </p>

    <label class="ai-dev__label" for="ai-studio-mcp-request">{{ requestLabel }}</label>
    <div class="ai-dev__composer" :class="{ 'is-invalid': Boolean(requestError), 'is-focused': composerFocused }">
      <textarea
        id="ai-studio-mcp-request"
        ref="requestInput"
        v-model="userRequest"
        class="ai-dev__textarea"
        rows="5"
        :maxlength="requestMax"
        :placeholder="requestPlaceholder"
        data-cy="ai-studio-mcp-request"
        @focus="composerFocused = true"
        @blur="composerFocused = false"
      />
      <button
        type="button"
        class="ai-dev__attach"
        :title="$t('Attach files')"
        :aria-label="$t('Attach files')"
        data-cy="ai-studio-mcp-attach"
        @click="openFilePicker"
      >
        <i class="fas fa-paperclip" aria-hidden="true" />
      </button>
      <input
        ref="fileInput"
        type="file"
        class="d-none"
        multiple
        data-cy="ai-studio-mcp-attachments"
        @change="onFilesSelected"
      >
    </div>
    <ul v-if="attachmentNames.length" class="ai-dev__files" data-cy="ai-studio-mcp-file-list">
      <li v-for="(name, index) in attachmentNames" :key="`${name}-${index}`" class="ai-dev__file">
        <i :class="fileIcon(name)" aria-hidden="true" />
        <span>{{ name }}</span>
        <button
          v-if="canRemoveAttachment(index)"
          type="button"
          class="ai-dev__file-remove"
          :aria-label="$t('Remove {{name}}', { name })"
          @click="removeAttachment(index)"
        >
          <i class="fas fa-times" aria-hidden="true" />
        </button>
      </li>
    </ul>
    <p class="ai-dev__hint">
      {{ $t("Only filenames go into the prompt. Reattach the files in your external AI agent.") }}
    </p>
    <p v-if="requestError" class="ai-dev__error" role="alert">{{ $t(requestError, { max: requestMax }) }}</p>
    <p v-if="fileError" class="ai-dev__error" role="alert" data-cy="ai-studio-mcp-file-error">{{ $t(fileError, { max: fileCountMax }) }}</p>

    <section v-if="isCreateProjectMode" class="ai-dev__section">
      <h6 class="ai-dev__section-title">{{ $t("Project Type") }}</h6>
      <div class="ai-dev__cards" role="radiogroup" :aria-label="$t('Project Type')">
        <label
          v-for="kind in projectTypes"
          :key="kind.value"
          class="ai-dev__card"
          :class="{ 'is-selected': projectKind === kind.value }"
          :data-cy="`ai-studio-mcp-kind-${kind.value}`"
        >
          <input
            v-model="projectKind"
            class="ai-dev__radio"
            type="radio"
            name="ai-studio-mcp-project-kind"
            :value="kind.value"
          >
          <span class="ai-dev__card-body">
            <span class="ai-dev__card-title">{{ $t(kind.label) }}</span>
            <span class="ai-dev__card-desc">{{ $t(kind.description) }}</span>
          </span>
        </label>
      </div>
    </section>

    <section class="ai-dev__section">
      <h6 class="ai-dev__section-title">{{ $t("Capabilities") }}</h6>
      <div class="ai-dev__cards" role="radiogroup" :aria-label="$t('Capabilities')">
        <label
          v-for="option in capabilities"
          :key="option.value"
          class="ai-dev__card"
          :class="{ 'is-selected': capability === option.value }"
          :data-cy="`ai-studio-mcp-capability-${option.value}`"
        >
          <input
            v-model="capability"
            class="ai-dev__radio"
            type="radio"
            name="ai-studio-mcp-capability"
            :value="option.value"
          >
          <span class="ai-dev__card-body">
            <span class="ai-dev__card-title">{{ $t(option.label) }}</span>
            <span class="ai-dev__card-desc">{{ $t(option.description) }}</span>
          </span>
        </label>
      </div>
    </section>

    <section v-if="showProcessStrategy" class="ai-dev__section" data-cy="ai-studio-mcp-strategy">
      <h6 class="ai-dev__section-title">{{ $t("Process strategy") }}</h6>
      <div class="ai-dev__cards" role="radiogroup" :aria-label="$t('Process strategy')">
        <label
          class="ai-dev__card"
          :class="{ 'is-selected': improveAction === improveActionCreate }"
        >
          <input
            v-model="improveAction"
            class="ai-dev__radio"
            type="radio"
            name="ai-studio-mcp-strategy"
            :value="improveActionCreate"
          >
          <span class="ai-dev__card-body">
            <span class="ai-dev__card-title">{{ $t("Create Independent Process") }}</span>
            <span class="ai-dev__card-desc">{{ $t("Build a new process from this request.") }}</span>
          </span>
        </label>
        <label
          class="ai-dev__card"
          :class="{ 'is-selected': improveAction === improveActionUpdate }"
        >
          <input
            v-model="improveAction"
            class="ai-dev__radio"
            type="radio"
            name="ai-studio-mcp-strategy"
            :value="improveActionUpdate"
          >
          <span class="ai-dev__card-body">
            <span class="ai-dev__card-title">{{ $t("Update Existing Process") }}</span>
            <span class="ai-dev__card-desc">{{ $t("Change the current process in place.") }}</span>
          </span>
        </label>
      </div>
    </section>

    <section v-if="showPluginFields" class="ai-dev__plugin" data-cy="ai-studio-mcp-plugin-setup">
      <div class="ai-dev__field">
        <label class="ai-dev__field-label" for="ai-studio-mcp-plugin-name">{{ $t("Plugin name") }}</label>
        <input
          id="ai-studio-mcp-plugin-name"
          v-model="pluginName"
          class="ai-dev__input"
          :class="{ 'is-invalid': Boolean(pluginNameValidation) }"
          autocomplete="off"
          data-cy="ai-studio-mcp-plugin-name"
          @input="pluginNameTouched = true"
        >
        <p class="ai-dev__hint">{{ $t("Must match the repository name. Your agent will reuse the plugin if it is already set up.") }}</p>
        <p v-if="pluginNameValidation" class="ai-dev__error" role="alert">{{ $t(pluginNameValidation) }}</p>
      </div>
      <div class="ai-dev__field">
        <label class="ai-dev__field-label" for="ai-studio-mcp-plugin-repo">{{ $t("Git repository URL") }}</label>
        <input
          id="ai-studio-mcp-plugin-repo"
          v-model="pluginRepositoryUrl"
          class="ai-dev__input"
          :class="{ 'is-invalid': Boolean(pluginRepoValidation) }"
          :placeholder="pluginRepoPlaceholder"
          autocomplete="off"
          data-cy="ai-studio-mcp-plugin-repository"
        >
        <p class="ai-dev__hint">{{ $t("The setup prompt uses this repository. Steps already done are skipped.") }}</p>
        <p v-if="pluginRepoValidation" class="ai-dev__error" role="alert">{{ $t(pluginRepoValidation) }}</p>
      </div>
      <div class="ai-dev__field">
        <label class="ai-dev__field-label" for="ai-studio-mcp-plugin-branch">{{ $t("Branch") }}</label>
        <input
          id="ai-studio-mcp-plugin-branch"
          v-model="pluginBranch"
          class="ai-dev__input"
          placeholder="main"
          autocomplete="off"
          data-cy="ai-studio-mcp-plugin-branch"
        >
      </div>
    </section>

    <p v-if="promptLoading" class="ai-dev__hint" role="status" data-cy="ai-studio-mcp-loading">
      {{ $t("Generating the prompt...") }}
    </p>
    <p v-if="promptError" class="ai-dev__error" role="alert" data-cy="ai-studio-mcp-error">
      {{ $t(promptError) }}
    </p>

    <div v-if="previewVisible" class="ai-dev__preview-wrap">
      <textarea
        ref="promptPreview"
        v-model="generatedPrompt"
        class="ai-dev__preview"
        rows="10"
        spellcheck="false"
        data-cy="ai-studio-mcp-prompt-preview"
        :aria-label="$t('Generated MCP prompt')"
      />
    </div>

    <div class="ai-dev__footer ai-dev__footer--split">
      <button
        v-if="!embedded"
        type="button"
        class="ai-dev__cancel"
        :disabled="busy"
        data-cy="ai-studio-mcp-cancel"
        @click="$emit('close')"
      >
        {{ $t("Cancel") }}
      </button>
      <div class="ai-dev__footer-actions">
        <button
          type="button"
          class="ai-dev__save ai-dev__save--outline"
          :disabled="busy"
          data-cy="ai-studio-mcp-save"
          @click="saveRequest"
        >
          {{ $t("Save") }}
        </button>
        <div class="ai-dev__copy">
          <button
            type="button"
            class="ai-dev__copy-main"
            :disabled="busy"
            data-cy="ai-studio-mcp-copy"
            @click="copyPrompt"
          >
            <i :class="copied ? 'fas fa-check' : 'far fa-copy'" aria-hidden="true" />
            {{ copied ? $t("Copied!") : $t("Copy Prompt") }}
          </button>
          <button
            type="button"
            class="ai-dev__copy-toggle"
            :disabled="busy"
            :aria-expanded="String(menuOpen)"
            :aria-label="$t('Prompt actions')"
            data-cy="ai-studio-mcp-copy-menu"
            @click="menuOpen = !menuOpen"
          >
            <i class="fas fa-caret-down" aria-hidden="true" />
          </button>
          <div v-if="menuOpen" class="ai-dev__menu" role="menu">
            <button
              type="button"
              class="ai-dev__menu-item"
              role="menuitem"
              data-cy="ai-studio-mcp-view-prompt"
              @click="togglePreview"
            >
              {{ previewVisible ? $t("Hide prompt") : $t("View prompt") }}
            </button>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<script>
import { copyPromptToClipboard } from "../../shared/clipboard";
import buildRequestPayload, { hasProcessStrategy, IMPROVE_ACTIONS } from "../requestPayload";
import { createPromptLoader } from "../promptsApi";
import { DEFAULT_PROJECT_TYPE } from "../projectTypes";
import { isPm3ToPm4MigrationEnabled } from "../aiStudioMcpRegistry";
import {
  BUILD_REQUIRED,
  CAPABILITIES,
  CAPABILITY_ADVANCED,
  CAPABILITY_STANDARD,
  IMPROVEMENT_FILE_COUNT,
  IMPROVEMENT_FILE_COUNT_ERROR,
  IMPROVEMENT_REQUEST_MAX,
  IMPROVEMENT_TOO_LONG,
  fileIcon,
  pluginNameError,
  pluginRepoError,
  readDraft,
  requestError as improvementRequestError,
  slugifyPluginName,
  usesPlugin,
  writeDraft,
} from "../aiDevelopmentForm";

const PROJECT_KIND_PM4 = "pm4";
const PROJECT_KIND_MIGRATION = "migration";

const emptyState = () => ({
  userRequest: "",
  attachmentFileList: [],
  improveAction: IMPROVE_ACTIONS.CREATE_INDEPENDENT,
  capability: CAPABILITY_STANDARD,
  projectKind: PROJECT_KIND_PM4,
  pluginName: "",
  pluginNameTouched: false,
  pluginRepositoryUrl: "",
  pluginBranch: "main",
  requestError: "",
  fileError: "",
  promptError: "",
  generatedPrompt: "",
  previewVisible: false,
  menuOpen: false,
  copied: false,
  busy: false,
  promptLoading: false,
  composerFocused: false,
});

export default {
  name: "AiStudioMcpPanel",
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
  data() {
    return {
      improveActionCreate: IMPROVE_ACTIONS.CREATE_INDEPENDENT,
      improveActionUpdate: IMPROVE_ACTIONS.UPDATE_EXISTING,
      requestMax: IMPROVEMENT_REQUEST_MAX,
      fileCountMax: IMPROVEMENT_FILE_COUNT,
      capabilities: CAPABILITIES,
      copiedTimer: null,
      ...emptyState(),
    };
  },
  computed: {
    assetContext() {
      return this.context;
    },
    isCreateProjectMode() {
      return this.mode === "create-project";
    },
    requestLabel() {
      return this.isCreateProjectMode
        ? this.$t("What would you like to build?")
        : this.$t("What would you like to improve?");
    },
    requestPlaceholder() {
      return this.isCreateProjectMode
        ? this.$t("Example: Employee PTO approval workflow.")
        : this.$t("Example: Change screen to dark mode.");
    },
    pm3ToPm4MigrationEnabled() {
      return isPm3ToPm4MigrationEnabled();
    },
    projectTypes() {
      const types = [
        {
          value: PROJECT_KIND_PM4,
          label: "PM4 Project",
          description: "Build or improve a PM4 project.",
        },
      ];
      if (this.pm3ToPm4MigrationEnabled) {
        types.push({
          value: PROJECT_KIND_MIGRATION,
          label: "PM3 to PM4 Migration",
          description: "Migration-oriented instructions.",
        });
      }
      return types;
    },
    setupProfile() {
      if (this.projectKind === PROJECT_KIND_MIGRATION && this.pm3ToPm4MigrationEnabled) {
        return this.capability === CAPABILITY_ADVANCED ? "migration" : "migration-classic";
      }
      return this.capability === CAPABILITY_ADVANCED ? "pm4" : DEFAULT_PROJECT_TYPE;
    },
    showPluginFields() {
      return usesPlugin(this.capability);
    },
    showProcessStrategy() {
      return !this.isCreateProjectMode && hasProcessStrategy(this.assetContext);
    },
    suggestedPluginName() {
      return slugifyPluginName(
        this.assetContext?.assetName || this.assetContext?.designerProjectTitle || "",
      ) || "plugin";
    },
    effectivePluginName() {
      const entered = this.pluginName.trim();
      if (this.pluginNameTouched && entered) {
        return entered;
      }
      return entered || this.suggestedPluginName;
    },
    pluginRepoPlaceholder() {
      return `https://github.com/org/${this.effectivePluginName || "plugin"}.git`;
    },
    pluginNameValidation() {
      return this.showPluginFields ? pluginNameError(this.effectivePluginName) : null;
    },
    pluginRepoValidation() {
      return this.showPluginFields
        ? pluginRepoError(this.pluginRepositoryUrl, this.effectivePluginName)
        : null;
    },
    wizardAttachmentCount() {
      return this.isCreateProjectMode ? (this.wizardDocumentNames || []).length : 0;
    },
    attachmentNames() {
      const wizardNames = this.isCreateProjectMode
        ? (this.wizardDocumentNames || []).map((name) => String(name))
        : [];
      return [...wizardNames, ...this.attachmentFileList.map((file) => file.name)];
    },
    origin() {
      return window.location.origin;
    },
  },
  watch: {
    capability(value) {
      if (usesPlugin(value) && !this.pluginNameTouched && !this.pluginName) {
        this.pluginName = this.suggestedPluginName;
      }
    },
    userRequest() {
      if (this.requestError) {
        this.requestError = this.validateRequestMessage() || "";
      }
    },
  },
  created() {
    this.promptLoader = createPromptLoader();
  },
  beforeDestroy() {
    this.discardPromptRequest();
    window.clearTimeout(this.copiedTimer);
  },
  methods: {
    fileIcon,
    show(options = {}) {
      this.resetForm();
      this.restoreDraft();
      if (options.userRequest) {
        this.userRequest = String(options.userRequest);
      }
      this.$nextTick(() => {
        if (!this.embedded) {
          this.$refs.requestInput?.focus();
        }
      });
    },
    resetForm() {
      this.discardPromptRequest();
      Object.assign(this, emptyState());
      this.pluginName = this.suggestedPluginName;
      this.pluginBranch = "main";
    },
    restoreDraft() {
      const draft = readDraft(this.assetContext);
      if (!draft) {
        return;
      }
      this.userRequest = String(draft.userRequest || "");
      this.capability = draft.capability === CAPABILITY_ADVANCED ? CAPABILITY_ADVANCED : CAPABILITY_STANDARD;
      this.projectKind = draft.projectKind === PROJECT_KIND_MIGRATION ? PROJECT_KIND_MIGRATION : PROJECT_KIND_PM4;
      this.improveAction = draft.improveAction === IMPROVE_ACTIONS.UPDATE_EXISTING
        ? IMPROVE_ACTIONS.UPDATE_EXISTING
        : IMPROVE_ACTIONS.CREATE_INDEPENDENT;
      this.pluginName = draft.pluginName || this.suggestedPluginName;
      this.pluginNameTouched = Boolean(draft.pluginNameTouched);
      this.pluginRepositoryUrl = draft.pluginRepositoryUrl || "";
      this.pluginBranch = draft.pluginBranch || "main";
    },
    persistDraft() {
      writeDraft(this.assetContext, {
        userRequest: this.userRequest,
        capability: this.capability,
        projectKind: this.projectKind,
        improveAction: this.improveAction,
        pluginName: this.effectivePluginName,
        pluginNameTouched: this.pluginNameTouched,
        pluginRepositoryUrl: this.pluginRepositoryUrl,
        pluginBranch: this.pluginBranch,
      });
    },
    openFilePicker() {
      this.$refs.fileInput?.click();
    },
    onFilesSelected(event) {
      const selected = Array.from(event.target.files || []);
      event.target.value = "";
      this.fileError = "";
      const next = [...this.attachmentFileList];
      for (const file of selected) {
        if (this.wizardAttachmentCount + next.length >= IMPROVEMENT_FILE_COUNT) {
          this.fileError = IMPROVEMENT_FILE_COUNT_ERROR;
          break;
        }
        next.push(file);
      }
      this.attachmentFileList = next;
    },
    canRemoveAttachment(index) {
      return index >= this.wizardAttachmentCount;
    },
    removeAttachment(index) {
      if (!this.canRemoveAttachment(index)) {
        return;
      }
      const fileIndex = index - this.wizardAttachmentCount;
      this.attachmentFileList = this.attachmentFileList.filter((_, i) => i !== fileIndex);
    },
    validateRequestMessage() {
      return improvementRequestError(this.userRequest, {
        required: this.isCreateProjectMode ? BUILD_REQUIRED : undefined,
      });
    },
    validateRequest() {
      this.requestError = this.validateRequestMessage() || "";
      if (this.requestError === IMPROVEMENT_TOO_LONG) {
        return false;
      }
      return !this.requestError;
    },
    validatePlugin() {
      if (!this.showPluginFields) {
        return true;
      }
      return !this.pluginNameValidation && !this.pluginRepoValidation;
    },
    saveRequest() {
      if (this.busy) {
        return;
      }
      if ([...this.userRequest.trim()].length > IMPROVEMENT_REQUEST_MAX) {
        this.requestError = IMPROVEMENT_TOO_LONG;
        return;
      }
      if (!this.validatePlugin()) {
        return;
      }
      this.persistDraft();
      ProcessMaker.alert(this.$t("Improvement request saved."), "success");
      this.$emit("close");
    },
    discardPromptRequest() {
      this.promptLoader?.cancel();
      this.promptLoading = false;
      this.busy = false;
    },
    buildPromptPayload() {
      return buildRequestPayload({
        origin: this.origin,
        context: this.assetContext,
        userRequest: this.userRequest,
        attachmentNames: this.attachmentNames,
        improveAction: this.improveAction,
        isCreateProjectMode: this.isCreateProjectMode,
        improvementType: this.capability,
        setupProfile: this.setupProfile,
        pluginName: this.effectivePluginName,
        repoUrl: this.pluginRepositoryUrl,
        branch: this.pluginBranch,
      });
    },
    async ensurePrompt() {
      if (!this.validateRequest() || !this.validatePlugin() || !this.assetContext) {
        this.previewVisible = false;
        return "";
      }
      this.promptError = "";
      this.busy = true;
      this.promptLoading = true;
      this.persistDraft();
      const result = await this.promptLoader.load(this.buildPromptPayload());
      this.promptLoading = false;
      this.busy = false;
      if (!result) {
        return "";
      }
      if (result.error) {
        this.promptError = result.error;
        return "";
      }
      this.generatedPrompt = result.content || "";
      if (!this.generatedPrompt) {
        this.promptError = "The prompt could not be generated. Try again.";
      }
      return this.generatedPrompt;
    },
    async copyPrompt() {
      this.menuOpen = false;
      const prompt = await this.ensurePrompt();
      if (!prompt) {
        return;
      }
      const previewEl = this.$refs.promptPreview;
      const mount = this.$el.closest(".modal-body") || this.$el;
      try {
        await copyPromptToClipboard(prompt, { mount, previewEl });
        this.copied = true;
        ProcessMaker.alert(this.$t("Prompt copied to clipboard"), "success");
        window.clearTimeout(this.copiedTimer);
        this.copiedTimer = window.setTimeout(() => {
          this.copied = false;
        }, 3000);
      } catch (error) {
        this.showPromptPreview();
        ProcessMaker.alert(this.$t("Clipboard functionality not available"), "danger");
      }
    },
    async togglePreview() {
      this.menuOpen = false;
      if (this.previewVisible) {
        this.previewVisible = false;
        return;
      }
      const prompt = this.generatedPrompt || await this.ensurePrompt();
      if (prompt) {
        this.showPromptPreview();
      }
    },
    showPromptPreview() {
      this.previewVisible = true;
      this.$nextTick(() => this.selectPromptPreview());
    },
    selectPromptPreview(attempt = 0) {
      const editor = this.$refs.promptPreview;
      if (!editor) {
        if (attempt < 8) {
          window.setTimeout(() => this.selectPromptPreview(attempt + 1), 30);
        }
        return;
      }
      editor.focus();
      editor.select();
      editor.setSelectionRange(0, editor.value.length);
      editor.scrollIntoView({ block: "nearest" });
      const selected = editor.selectionStart === 0 && editor.selectionEnd === editor.value.length;
      if (!selected && attempt < 8) {
        window.setTimeout(() => this.selectPromptPreview(attempt + 1), 30);
      }
    },
  },
};
</script>

<style scoped>
.ai-dev--embedded {
  padding: 0;
}

.ai-dev__embedded-title {
  margin: 0 0 0.75rem;
  font-size: 1.15rem;
  font-weight: 700;
  color: #2f3542;
}

.ai-dev__context {
  margin: 0 0 0.85rem;
  font-size: 0.85rem;
  color: #3d4654;
}

.ai-dev__context-badge {
  display: inline-block;
  font-size: 0.7rem;
  font-weight: 600;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  color: #1572c2;
  background: #eef5fc;
  padding: 0.15rem 0.45rem;
  border-radius: 4px;
  margin-right: 0.35rem;
  vertical-align: middle;
}

.ai-dev__label,
.ai-dev__section-title {
  display: block;
  margin: 0 0 0.45rem;
  font-size: 0.95rem;
  font-weight: 700;
  color: #2f3542;
}

.ai-dev__composer {
  position: relative;
  border: 1px solid #d5dbe3;
  border-radius: 6px;
  background: #fff;
}

.ai-dev__composer.is-focused {
  border-color: #2f80ed;
  box-shadow: 0 0 0 1px #2f80ed;
}

.ai-dev__composer.is-invalid {
  border-color: #dc3545;
  box-shadow: none;
}

.ai-dev__textarea {
  display: block;
  width: 100%;
  min-height: 118px;
  resize: vertical;
  border: 0;
  outline: none;
  padding: 0.7rem 0.8rem 2.4rem;
  font-size: 0.9rem;
  line-height: 1.45;
  color: #2f3542;
  background: transparent;
}

.ai-dev__textarea::placeholder {
  color: #9aa3af;
}

.ai-dev__attach {
  position: absolute;
  left: 0.65rem;
  bottom: 0.55rem;
  width: 1.7rem;
  height: 1.7rem;
  border: 0;
  border-radius: 50%;
  background: #eef1f5;
  color: #6b7280;
  display: inline-flex;
  align-items: center;
  justify-content: center;
}

.ai-dev__hint {
  margin: 0.4rem 0 0;
  font-size: 0.78rem;
  color: #8b93a1;
}

.ai-dev__error {
  margin: 0.35rem 0 0;
  font-size: 0.78rem;
  color: #dc3545;
}

.ai-dev__files {
  list-style: none;
  display: flex;
  flex-wrap: wrap;
  gap: 0.4rem;
  margin: 0.55rem 0 0;
  padding: 0;
}

.ai-dev__file {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  font-size: 0.82rem;
  color: #3d4654;
  background: #eef1f5;
  border-radius: 999px;
  padding: 0.22rem 0.55rem 0.22rem 0.5rem;
}

.ai-dev__file-remove {
  border: 0;
  background: transparent;
  color: #8b93a1;
  padding: 0;
}

.ai-dev__section {
  margin-top: 1.15rem;
}

.ai-dev__cards {
  display: grid;
  grid-template-columns: 1fr 1fr;
  gap: 0.65rem;
}

.ai-dev__card {
  display: flex;
  align-items: flex-start;
  gap: 0.55rem;
  margin: 0;
  padding: 0.7rem 0.75rem;
  border: 1px solid #d9dee6;
  border-radius: 8px;
  background: #fff;
  cursor: pointer;
}

.ai-dev__card.is-selected {
  border-color: #2f80ed;
  background: #f3f8ff;
}

.ai-dev__radio {
  margin-top: 0.2rem;
  accent-color: #2f80ed;
}

.ai-dev__card-body {
  display: flex;
  flex-direction: column;
  min-width: 0;
}

.ai-dev__card-title {
  font-size: 0.9rem;
  font-weight: 700;
  color: #2f3542;
  line-height: 1.25;
}

.ai-dev__card-desc {
  margin-top: 0.15rem;
  font-size: 0.75rem;
  color: #8b93a1;
  line-height: 1.3;
}

.ai-dev__plugin {
  margin-top: 1rem;
  padding: 0.85rem 0.9rem 0.2rem;
  border: 1px solid #e5e7eb;
  border-radius: 8px;
  background: #fafbfc;
}

.ai-dev__field {
  margin-bottom: 0.75rem;
}

.ai-dev__field-label {
  display: block;
  margin-bottom: 0.3rem;
  font-size: 0.8rem;
  font-weight: 600;
  color: #3d4654;
}

.ai-dev__input {
  display: block;
  width: 100%;
  border: 1px solid #d5dbe3;
  border-radius: 6px;
  padding: 0.45rem 0.6rem;
  font-size: 0.875rem;
}

.ai-dev__input.is-invalid {
  border-color: #dc3545;
}

.ai-dev__preview-wrap {
  margin-top: 1rem;
}

.ai-dev__preview {
  display: block;
  width: 100%;
  min-height: 180px;
  margin-top: 0;
  border: 1px solid #d5dbe3;
  border-radius: 6px;
  padding: 0.75rem;
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: 0.78rem;
  line-height: 1.45;
}

.ai-dev__footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-top: 1.15rem;
  padding-top: 0.95rem;
  border-top: 1px solid #eceff3;
}

.ai-dev__footer-actions {
  display: inline-flex;
  align-items: center;
  gap: 0.5rem;
  margin-left: auto;
}

.ai-dev__cancel,
.ai-dev__save {
  border: 1px solid #d5dbe3;
  border-radius: 6px;
  background: #fff;
  color: #4b5563;
  font-size: 0.875rem;
  padding: 0.42rem 0.85rem;
}

.ai-dev__save--outline {
  border-color: #1d6fd8;
  color: #1d6fd8;
}

.ai-dev__copy {
  position: relative;
  display: inline-flex;
}

.ai-dev__copy-main,
.ai-dev__copy-toggle {
  border: 0;
  background: #1d6fd8;
  color: #fff;
  font-size: 0.875rem;
  font-weight: 600;
  height: 2.15rem;
}

.ai-dev__copy-main {
  display: inline-flex;
  align-items: center;
  gap: 0.4rem;
  border-radius: 6px 0 0 6px;
  padding: 0 0.85rem;
}

.ai-dev__copy-toggle {
  border-left: 1px solid rgba(255, 255, 255, 0.28);
  border-radius: 0 6px 6px 0;
  padding: 0 0.6rem;
}

.ai-dev__copy-main:disabled,
.ai-dev__copy-toggle:disabled,
.ai-dev__save:disabled,
.ai-dev__cancel:disabled {
  opacity: 0.65;
}

.ai-dev__menu {
  position: absolute;
  right: 0;
  bottom: calc(100% + 0.35rem);
  min-width: 9.5rem;
  background: #fff;
  border: 1px solid #e5e7eb;
  border-radius: 6px;
  box-shadow: 0 8px 20px rgba(16, 24, 40, 0.12);
  z-index: 2;
}

.ai-dev__menu-item {
  display: block;
  width: 100%;
  border: 0;
  background: transparent;
  text-align: left;
  padding: 0.5rem 0.75rem;
  font-size: 0.85rem;
  color: #2f3542;
}

.ai-dev__menu-item:hover {
  background: #f4f7fb;
}

@media (max-width: 575.98px) {
  .ai-dev__cards {
    grid-template-columns: 1fr;
  }

  .ai-dev__footer--split {
    flex-wrap: wrap;
    gap: 0.65rem;
  }
}
</style>

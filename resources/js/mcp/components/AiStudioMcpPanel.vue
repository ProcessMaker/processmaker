<template>
  <div
    class="ai-studio-mcp-shell"
    :class="{ 'ai-studio-mcp-shell--embedded': embedded }"
    :data-cy="embedded ? 'ai-studio-mcp-embedded' : null"
  >
    <button
      v-if="!embedded"
      type="button"
      class="ai-studio-mcp-compose__close btn btn-link"
      :aria-label="$t('Close')"
      @click="$emit('close')"
    >
      <i class="fas fa-times" />
    </button>

    <div v-if="modalPhase === 'compose'" class="ai-studio-mcp-compose">
      <h2 v-if="!embedded" class="ai-studio-mcp-compose__headline">
        {{ $t("Hi, what can I help you with?") }}
      </h2>
      <p v-if="isCreateProjectMode && !embedded" class="ai-studio-mcp-compose__create-lede">
        {{
          $t(
            "Your project was created. Pick a project type below (PM4 or PM3 to PM4 migration, with or without a plugin), then review and copy one combined prompt for your IDE agent.",
          )
        }}
      </p>
      <p v-if="embedded" class="ai-studio-mcp-compose__embedded-lede">
        {{ embeddedLede }}
      </p>

      <p v-if="assetContext && !embedded" class="ai-studio-mcp-compose__context">
        <span class="ai-studio-mcp-compose__context-badge">{{ assetContext.assetType }}</span>
        {{ assetContext.assetName }}
        <span class="text-muted">· ID {{ assetContext.assetId }}</span>
        <template v-if="assetContext.designerProjectTitle">
          <span class="text-muted"> · {{ assetContext.designerProjectTitle }}</span>
        </template>
      </p>
      <p
        v-else-if="assetContext && embedded"
        class="ai-studio-mcp-compose__context ai-studio-mcp-compose__context--embedded"
      >
        <span class="ai-studio-mcp-compose__context-badge">{{ assetContext.assetType }}</span>
        {{ assetContext.assetName }}
      </p>

      <div
        class="ai-studio-mcp-composer"
        :class="{ 'is-focused': composerFocused }"
      >
        <div class="ai-studio-mcp-composer__body">
          <textarea
            id="ai-studio-mcp-request"
            ref="requestInput"
            v-model="userRequest"
            class="ai-studio-mcp-composer__input"
            rows="5"
            maxlength="10000"
            :placeholder="$t('Send a message to AI Studio MCP')"
            data-cy="ai-studio-mcp-request"
            @focus="composerFocused = true"
            @blur="composerFocused = false"
            @input="onComposerInput"
            @keydown="onComposerKeydown"
          />
        </div>
        <div class="ai-studio-mcp-composer__footer">
          <button
            type="button"
            class="ai-studio-mcp-composer__icon-btn ai-studio-mcp-composer__attach"
            :title="$t('Attach files')"
            data-cy="ai-studio-mcp-attach"
            @click="openFilePicker"
          >
            <i class="fas fa-plus" />
          </button>
          <button
            type="button"
            class="ai-studio-mcp-composer__icon-btn ai-studio-mcp-composer__submit"
            :class="{ 'is-ready': canGenerate, 'is-listening': isListening }"
            :title="composerSubmitTitle"
            data-cy="ai-studio-mcp-generate"
            :disabled="promptLoading"
            :aria-busy="promptLoading ? 'true' : 'false'"
            @click="onComposerSubmitClick"
          >
            <i :class="composerSubmitIconClass" />
          </button>
        </div>
        <input
          ref="fileInput"
          type="file"
          class="d-none"
          multiple
          data-cy="ai-studio-mcp-attachments"
          @change="onFilesSelected"
        >
      </div>

      <p
        v-if="promptLoading"
        class="ai-studio-mcp-compose__hint"
        role="status"
        data-cy="ai-studio-mcp-loading"
      >
        {{ $t("Generating the prompt...") }}
      </p>
      <p
        v-if="promptError"
        class="text-danger small mb-2"
        role="alert"
        data-cy="ai-studio-mcp-error"
      >
        {{ $t(promptError) }}
      </p>

      <p class="ai-studio-mcp-compose__hint">
        {{ $t("File names are included in the prompt. Attach the files again in your AI agent.") }}
      </p>

      <div v-if="attachmentNames.length" class="ai-studio-mcp-attachment-chips">
        <span
          v-for="(name, index) in attachmentNames"
          :key="`${name}-${index}`"
          class="ai-studio-mcp-attachment-chip"
        >
          <i class="fas fa-paperclip mr-1" />
          {{ name }}
          <button
            v-if="canRemoveAttachment(index)"
            type="button"
            class="ai-studio-mcp-attachment-chip__remove"
            :aria-label="$t('Remove')"
            @click="removeAttachment(index)"
          >
            <i class="fas fa-times" />
          </button>
        </span>
      </div>

      <div
        v-if="!isCreateProjectMode"
        class="ai-studio-mcp-improvement-types"
        data-cy="ai-studio-mcp-improvement-types"
      >
        <div class="ai-studio-mcp-more-panel__label">{{ $t("Improvement type") }}</div>
        <b-form-radio
          v-for="type in improvementTypes"
          :key="type.value"
          v-model="improvementType"
          name="ai-studio-mcp-improvement-type"
          :value="type.value"
          class="mb-2"
          :data-cy="`ai-studio-mcp-type-${type.value}`"
        >
          {{ $t(type.label) }}
          <small class="text-muted d-block">{{ $t(type.description) }}</small>
        </b-form-radio>
      </div>

      <div class="ai-studio-mcp-suggestions">
        <button
          v-for="chip in suggestionChips"
          :key="chip.id"
          type="button"
          class="ai-studio-mcp-suggestion-chip"
          @click="applySuggestion(chip)"
        >
          {{ chip.label }}
        </button>
        <button
          v-if="showMorePanel"
          type="button"
          class="ai-studio-mcp-suggestion-chip ai-studio-mcp-suggestion-chip--options"
          :class="{ 'is-active': showMoreOptions }"
          :aria-expanded="showMoreOptions ? 'true' : 'false'"
          data-cy="ai-studio-mcp-more-options"
          @click="showMoreOptions = !showMoreOptions"
        >
          <img
            :src="sparklesIcon"
            alt=""
            class="ai-studio-mcp-suggestion-chip__sparkles"
            aria-hidden="true"
          />
          <span class="ai-studio-mcp-suggestion-chip__options-label">{{ moreOptionsChipLabel }}</span>
          <i
            class="fas fa-chevron-down ai-studio-mcp-suggestion-chip__chevron"
            :class="{ 'is-open': showMoreOptions }"
            aria-hidden="true"
          />
        </button>
      </div>

      <b-collapse
        v-if="showMorePanel"
        v-model="showMoreOptions"
        class="ai-studio-mcp-more-panel"
      >
        <div v-if="isCreateProjectMode" class="ai-studio-mcp-more-panel__section">
          <div class="ai-studio-mcp-more-panel__label">{{ $t("Agent setup type") }}</div>
          <b-form-radio
            v-for="type in projectTypeOptions"
            :key="type.value"
            v-model="setupProfile"
            name="ai-studio-mcp-setup-profile"
            :value="type.value"
            class="mb-2"
            :data-cy="`ai-studio-mcp-type-${type.value}`"
          >
            {{ $t(type.label) }}
            <small class="text-muted d-block">{{ $t(type.note) }}</small>
          </b-form-radio>
        </div>
        <div v-else-if="showProcessStrategy" class="ai-studio-mcp-more-panel__section">
          <div class="ai-studio-mcp-more-panel__label">{{ $t("Process strategy") }}</div>
          <b-form-radio
            v-model="processStrategy"
            name="ai-studio-mcp-strategy"
            :value="processStrategyCreate"
            class="mb-2"
          >
            {{ $t("Create Independent Process") }}
          </b-form-radio>
          <b-form-radio
            v-model="processStrategy"
            name="ai-studio-mcp-strategy"
            :value="processStrategyUpdate"
          >
            {{ $t("Update Existing Process") }}
          </b-form-radio>
        </div>
      </b-collapse>

      <div
        v-if="showPluginFields"
        class="ai-studio-mcp-plugin-setup"
        data-cy="ai-studio-mcp-plugin-setup"
      >
        <div class="ai-studio-mcp-more-panel__label">{{ $t("Plugin repository") }}</div>
        <p class="ai-studio-mcp-plugin-setup__hint">
          {{ $t("Included in the setup prompt below. Use an empty repository; name must match the repo.") }}
        </p>
        <div class="form-group mb-2">
          <label class="ai-studio-mcp-plugin-setup__label" for="ai-studio-mcp-plugin-name">
            {{ $t("Plugin name") }}
          </label>
          <input
            id="ai-studio-mcp-plugin-name"
            v-model="pluginName"
            type="text"
            class="form-control"
            :class="{ 'is-invalid': pluginNameInvalid }"
            data-cy="ai-studio-mcp-plugin-name"
            autocomplete="off"
            @input="pluginNameTouched = true"
          />
          <small v-if="pluginNameInvalid" class="text-danger">
            {{ $t("Only letters, numbers, dots, dashes and underscores are allowed.") }}
          </small>
        </div>
        <div class="form-group mb-2">
          <label class="ai-studio-mcp-plugin-setup__label" for="ai-studio-mcp-plugin-repo">
            {{ $t("Git repository URL") }}
          </label>
          <input
            id="ai-studio-mcp-plugin-repo"
            v-model="pluginRepositoryUrl"
            type="url"
            class="form-control"
            :class="{ 'is-invalid': pluginRepoMismatch }"
            :placeholder="pluginRepoPlaceholder"
            data-cy="ai-studio-mcp-plugin-repository"
            autocomplete="off"
          />
          <small v-if="pluginRepoMismatch" class="text-danger">
            {{ $t("Plugin name must match the repository name.") }}
          </small>
        </div>
        <div class="form-group mb-0">
          <label class="ai-studio-mcp-plugin-setup__label" for="ai-studio-mcp-plugin-branch">
            {{ $t("Branch") }}
          </label>
          <input
            id="ai-studio-mcp-plugin-branch"
            v-model="pluginBranch"
            type="text"
            class="form-control"
            placeholder="main"
            data-cy="ai-studio-mcp-plugin-branch"
            autocomplete="off"
          />
        </div>
      </div>

    </div>

    <div
      v-if="!embedded && modalPhase === 'compose'"
      class="ai-studio-mcp-compose__footer"
    >
      <button
        type="button"
        class="ai-studio-mcp-compose__cancel-btn"
        data-cy="ai-studio-mcp-cancel"
        @click="$emit('close')"
      >
        {{ $t("Cancel") }}
      </button>
    </div>

    <div v-if="modalPhase === 'preview'" class="ai-studio-mcp-preview">
        <h2 class="ai-studio-mcp-compose__headline">
          {{ $t("Edit your prompt") }}
        </h2>
        <p class="ai-studio-mcp-preview__lede">
          {{ $t("Edit if needed, then copy and paste into your MCP agent.") }}
        </p>
        <div class="ai-studio-mcp-prompt-card">
          <textarea
            ref="promptEditor"
            v-model="generatedPrompt"
            class="ai-studio-mcp-prompt-card__editor"
            rows="18"
            spellcheck="false"
            data-cy="ai-studio-mcp-prompt-preview"
            :aria-label="$t('Generated MCP prompt')"
            @input="promptCopied = false"
          />
        </div>
        <div class="ai-studio-mcp-preview__actions">
          <button
            type="button"
            class="ai-studio-mcp-preview__copy"
            data-cy="ai-studio-mcp-copy"
            @click="copyPrompt"
          >
            <i :class="promptCopied ? 'fas fa-check mr-2' : 'fas fa-copy mr-2'" />
            {{ promptCopied ? $t("Copied") : $t("Copy prompt") }}
          </button>
          <button type="button" class="btn btn-link btn-sm" @click="backToCompose">
            <i class="fas fa-arrow-left mr-1" />
            {{ $t("Back to request") }}
          </button>
        </div>
    </div>
  </div>
</template>

<script>
import { copyPromptToClipboard } from "../../shared/clipboard";
import {
  createSpeechRecognition,
  isSpeechRecognitionSupported,
} from "../../shared/speechRecognition";
import { extractRepoName, stripUrlUserInfo } from "../repoUrl";
import { createPromptLoader, variantForProfile } from "../promptsApi";
import {
  availableProjectTypes,
  DEFAULT_PROJECT_TYPE,
  findProjectType,
  projectTypeUsesPlugin,
} from "../projectTypes";
import { DEFAULT_IMPROVEMENT_TYPE, IMPROVEMENT_TYPES } from "../improvementTypes";
import { buildSuggestionChips } from "../aiStudioMcpSuggestions";
import { isPm3ToPm4MigrationEnabled } from "../aiStudioMcpRegistry";
import { AI_STUDIO_SPARKLES_ICON } from "../aiStudioMcpIcons";

const PROCESS_STRATEGY = {
  CREATE_INDEPENDENT: "create_independent",
  UPDATE_EXISTING: "update_existing",
};

const PLUGIN_NAME_PATTERN = /^[A-Za-z0-9._-]+$/;

function slugifyPluginName(title) {
  return String(title ?? "")
    .normalize("NFD")
    .replace(/[\u0300-\u036f]/g, "")
    .toLowerCase()
    .replace(/[^a-z0-9._-]+/g, "-")
    .replace(/^-+|-+$/g, "");
}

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
    /** Project wizard SOW file names (create-project mode, no upload in modal). */
    wizardDocumentNames: {
      type: Array,
      default: () => [],
    },
  },
  data() {
    return {
      userRequest: "",
      attachmentFileList: [],
      processStrategy: PROCESS_STRATEGY.CREATE_INDEPENDENT,
      processStrategyCreate: PROCESS_STRATEGY.CREATE_INDEPENDENT,
      processStrategyUpdate: PROCESS_STRATEGY.UPDATE_EXISTING,
      setupProfile: DEFAULT_PROJECT_TYPE,
      improvementType: DEFAULT_IMPROVEMENT_TYPE,
      improvementTypes: IMPROVEMENT_TYPES,
      pluginName: "",
      pluginNameTouched: false,
      pluginRepositoryUrl: "",
      pluginBranch: "",
      composerFocused: false,
      showMoreOptions: false,
      modalPhase: "compose",
      generatedPrompt: "",
      promptCopied: false,
      promptLoading: false,
      promptError: "",
      isListening: false,
      voiceBaseText: "",
      speechRecognition: null,
    };
  },
  watch: {
    // An answer for older values must never be shown.
    promptInputs() {
      this.discardPromptRequest();
    },
    userRequest() {
      this.$nextTick(() => this.resizeComposer());
    },
    setupProfile(profile) {
      if (findProjectType(profile)?.migration && !this.pm3ToPm4MigrationEnabled) {
        this.setupProfile = DEFAULT_PROJECT_TYPE;
        return;
      }
      if (
        this.isCreateProjectMode
        && projectTypeUsesPlugin(profile)
        && !this.pluginNameTouched
      ) {
        this.pluginName = this.suggestedPluginName;
      }
    },
  },
  computed: {
    sparklesIcon() {
      return AI_STUDIO_SPARKLES_ICON;
    },
    composerMaxHeightPx() {
      return Math.min(Math.round(window.innerHeight * 0.45), 400);
    },
    assetContext() {
      return this.context;
    },
    pm3ToPm4MigrationEnabled() {
      return isPm3ToPm4MigrationEnabled();
    },
    suggestionChips() {
      return buildSuggestionChips({
        assetType: this.assetContext?.assetType,
        assetName: this.assetContext?.assetName,
        translate: (key, replacements) => this.$t(key, replacements),
        mode: this.mode,
        migrationEnabled: this.pm3ToPm4MigrationEnabled,
      });
    },
    isCreateProjectMode() {
      return this.mode === "create-project";
    },
    showMorePanel() {
      return this.isCreateProjectMode || this.showProcessStrategy;
    },
    moreOptionsChipLabel() {
      if (this.isCreateProjectMode) {
        return this.$t("Agent setup");
      }
      return this.$t("Process options");
    },
    wizardAttachmentCount() {
      return this.mode === "create-project"
        ? (this.wizardDocumentNames || []).length
        : 0;
    },
    showProcessStrategy() {
      const type = (this.assetContext?.assetType || "").toLowerCase();
      return type === "process" || type === "project";
    },
    attachmentNames() {
      const wizardNames = this.mode === "create-project"
        ? (this.wizardDocumentNames || []).map((name) => String(name))
        : [];
      const uploaded = this.attachmentFileList.map((file) => file.name);
      return [...wizardNames, ...uploaded];
    },
    promptInputs() {
      return this.assetContext ? JSON.stringify(this.buildPromptPayload()) : "";
    },
    canGenerate() {
      return this.userRequest.trim().length > 0 && !!this.assetContext;
    },
    isSpeechSupported() {
      return isSpeechRecognitionSupported();
    },
    composerSubmitTitle() {
      if (this.canGenerate) {
        return this.$t("Review prompt");
      }
      if (this.isListening) {
        return this.$t("Stop listening");
      }
      if (!this.isSpeechSupported) {
        return this.$t("Speech recognition is not supported in this browser");
      }
      return this.$t("Dictate your request");
    },
    composerSubmitIconClass() {
      if (this.canGenerate) {
        return "fas fa-arrow-up";
      }
      if (this.isListening) {
        return "fas fa-stop";
      }
      return "fas fa-microphone";
    },
    origin() {
      return window.location.origin;
    },
    embeddedLede() {
      if (this.mode === "create-project") {
        return this.$t(
          "Describe what you want your agent to do in the IDE. Copy the prompt when you are ready—saving the project here is unchanged.",
        );
      }
      return this.$t("Describe your request, then review and copy the prompt.");
    },
    projectTypeOptions() {
      return availableProjectTypes(this.pm3ToPm4MigrationEnabled);
    },
    setupUsesPluginWorkspace() {
      return projectTypeUsesPlugin(this.setupProfile);
    },
    showPluginFields() {
      return this.isCreateProjectMode && this.setupUsesPluginWorkspace && this.modalPhase === "compose";
    },
    suggestedPluginName() {
      return slugifyPluginName(
        this.assetContext?.assetName || this.assetContext?.designerProjectTitle || "",
      );
    },
    effectivePluginName() {
      const entered = this.pluginName.trim();
      if (this.pluginNameTouched && entered) {
        return entered;
      }
      return this.suggestedPluginName;
    },
    pluginRepoPlaceholder() {
      const name = this.effectivePluginName || "plugin";
      return `https://github.com/org/${name}.git`;
    },
    pluginNameInvalid() {
      const name = this.effectivePluginName;
      return name !== "" && !PLUGIN_NAME_PATTERN.test(name);
    },
    pluginRepoMismatch() {
      const url = this.pluginRepositoryUrl.trim();
      if (!url || !this.effectivePluginName) {
        return false;
      }
      const repoName = extractRepoName(stripUrlUserInfo(url));
      return Boolean(repoName && repoName !== this.effectivePluginName);
    },
  },
  created() {
    this.promptLoader = createPromptLoader();
  },
  beforeDestroy() {
    this.discardPromptRequest();
    this.stopVoiceInput();
  },
  methods: {
    show(options = {}) {
      this.resetForm();
      if (options.userRequest) {
        this.userRequest = String(options.userRequest);
      }
      this.$nextTick(() => {
        this.resizeComposer(true);
        if (!this.embedded) {
          this.$refs.requestInput?.focus();
        }
      });
    },
    resetForm() {
      this.discardPromptRequest();
      this.stopVoiceInput();
      this.userRequest = "";
      this.attachmentFileList = [];
      this.processStrategy = PROCESS_STRATEGY.CREATE_INDEPENDENT;
      this.setupProfile = DEFAULT_PROJECT_TYPE;
      this.improvementType = DEFAULT_IMPROVEMENT_TYPE;
      this.pluginName = "";
      this.pluginNameTouched = false;
      this.pluginRepositoryUrl = "";
      this.pluginBranch = "";
      this.showMoreOptions = false;
      this.composerFocused = false;
      this.modalPhase = "compose";
      this.generatedPrompt = "";
      this.promptCopied = false;
    },
    openFilePicker() {
      this.$refs.fileInput?.click();
    },
    onFilesSelected(event) {
      const { files } = event.target;
      if (!files?.length) {
        return;
      }
      this.attachmentFileList = [...this.attachmentFileList, ...Array.from(files)];
      event.target.value = "";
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
    onComposerInput() {
      this.resizeComposer(true);
    },
    onComposerKeydown() {
      this.$nextTick(() => this.resizeComposer(true));
    },
    resizeComposer(scrollCaretIntoView = false) {
      const el = this.$refs.requestInput;
      if (!el) {
        return;
      }
      const max = this.composerMaxHeightPx;
      el.style.height = "0px";
      const contentHeight = el.scrollHeight;
      const minInputPx = 88;
      const next = Math.min(contentHeight, max);
      el.style.height = `${Math.max(next, minInputPx)}px`;
      el.style.overflowY = contentHeight > max ? "auto" : "hidden";

      if (scrollCaretIntoView && document.activeElement === el) {
        this.scrollCaretIntoView(el);
      }
    },
    scrollCaretIntoView(el) {
      const lineHeight = parseFloat(window.getComputedStyle(el).lineHeight) || 22;
      const { selectionStart } = el;
      const before = el.value.slice(0, selectionStart);
      const lines = before.split("\n").length;
      const caretY = (lines - 1) * lineHeight;
      const viewTop = el.scrollTop;
      const viewBottom = viewTop + el.clientHeight - lineHeight;
      if (caretY < viewTop) {
        el.scrollTop = Math.max(0, caretY - lineHeight);
      } else if (caretY > viewBottom) {
        el.scrollTop = caretY - el.clientHeight + lineHeight * 2;
      }
    },
    applySuggestion(chip) {
      if (chip.setupProfile) {
        this.setupProfile = chip.setupProfile;
        if (chip.setupProfile !== DEFAULT_PROJECT_TYPE) {
          this.showMoreOptions = true;
        }
      }
      const trimmed = this.userRequest.trim();
      const placeholderOnly = this.suggestionChips.some(
        (item) => item.text === trimmed,
      );
      if (!trimmed || placeholderOnly) {
        this.userRequest = chip.text;
      } else if (!trimmed.includes(chip.text)) {
        this.userRequest = `${trimmed}\n\n${chip.text}`;
      }
      this.$nextTick(() => {
        this.resizeComposer(true);
        this.$refs.requestInput?.focus();
      });
    },
    onComposerSubmitClick() {
      if (this.canGenerate) {
        this.showPromptPreview();
        return;
      }
      this.toggleVoiceInput();
    },
    toggleVoiceInput() {
      if (this.isListening) {
        this.stopVoiceInput();
        return;
      }
      if (!this.isSpeechSupported) {
        ProcessMaker.alert(
          this.$t("Speech recognition is not supported in this browser. Try Chrome or Edge."),
          "warning",
        );
        return;
      }
      this.startVoiceInput();
    },
    startVoiceInput() {
      this.stopVoiceInput();
      this.voiceBaseText = this.userRequest;
      if (this.voiceBaseText && !/\s$/.test(this.voiceBaseText)) {
        this.voiceBaseText = `${this.voiceBaseText} `;
      }
      try {
        this.speechRecognition = createSpeechRecognition({
          onResult: ({ interim, final }) => {
            if (final) {
              this.voiceBaseText = `${this.voiceBaseText}${final}`;
            }
            this.userRequest = `${this.voiceBaseText}${interim}`.trimEnd();
            this.$nextTick(() => this.resizeComposer(true));
          },
          onError: (event) => {
            this.isListening = false;
            if (event.error === "not-allowed" || event.error === "service-not-allowed") {
              ProcessMaker.alert(
                this.$t("Microphone access was denied. Allow the microphone in your browser settings."),
                "warning",
              );
              return;
            }
            if (event.error === "no-speech") {
              ProcessMaker.alert(this.$t("No speech was detected. Try again."), "warning");
              return;
            }
            if (event.error !== "aborted") {
              ProcessMaker.alert(this.$t("Speech recognition failed. Try again."), "warning");
            }
          },
          onEnd: () => {
            this.isListening = false;
            this.speechRecognition = null;
          },
        });
        this.isListening = true;
        this.speechRecognition.start();
      } catch (error) {
        this.isListening = false;
        this.speechRecognition = null;
        ProcessMaker.alert(this.$t("Unable to start speech recognition."), "warning");
      }
    },
    stopVoiceInput() {
      if (!this.speechRecognition) {
        this.isListening = false;
        return;
      }
      try {
        this.speechRecognition.onend = null;
        this.speechRecognition.stop();
      } catch (error) {
        // ignore stop errors
      }
      this.speechRecognition = null;
      this.isListening = false;
    },
    backToCompose() {
      this.modalPhase = "compose";
      this.promptCopied = false;
      this.$nextTick(() => {
        this.resizeComposer(true);
        this.$refs.requestInput?.focus();
      });
    },
    discardPromptRequest() {
      this.promptLoader.cancel();
      this.promptLoading = false;
      this.promptError = "";
    },
    async showPromptPreview() {
      if (!this.canGenerate || this.promptLoading) {
        return;
      }
      this.stopVoiceInput();
      this.discardPromptRequest();
      this.promptLoading = true;
      const result = await this.promptLoader.load(this.buildPromptPayload());
      if (!result) {
        return;
      }
      this.promptLoading = false;
      if (result.error) {
        this.promptError = result.error;
        return;
      }
      this.generatedPrompt = result.content;
      this.modalPhase = "preview";
      this.promptCopied = false;
      this.$nextTick(() => this.focusPromptEditor({ selectAll: true }));
    },
    focusPromptEditor({ selectAll = false } = {}) {
      const el = this.$refs.promptEditor;
      if (!el) {
        return;
      }
      el.focus();
      if (selectAll && el.value) {
        el.setSelectionRange(0, el.value.length);
      }
    },
    /** Fields of the prompt request. Creating a project also asks for the workspace setup. */
    buildPromptPayload() {
      const context = this.assetContext;
      const title = context.designerProjectTitle || (this.isCreateProjectMode ? context.assetName : "");
      const payload = {
        scenario: "request",
        pm_base_url: this.origin,
        asset_type: String(context.assetType || "").toLowerCase(),
        asset_id: context.assetId,
        asset_name: context.assetName,
        designer_project_id: context.designerProjectId,
        designer_project_title: title,
        user_request: this.userRequest,
        attachment_names: this.attachmentNames,
        process_strategy: this.showProcessStrategy
          ? this.processStrategy
          : PROCESS_STRATEGY.CREATE_INDEPENDENT,
      };

      if (!this.isCreateProjectMode) {
        return { ...payload, improvement_type: this.improvementType };
      }

      payload.variant = variantForProfile(this.setupProfile);
      if (!this.setupUsesPluginWorkspace) {
        return payload;
      }

      return {
        ...payload,
        plugin_name: this.effectivePluginName,
        repo_url: stripUrlUserInfo(this.pluginRepositoryUrl),
        branch: this.pluginBranch.trim(),
        plugin_mode: "create",
      };
    },
    copyPrompt() {
      const previewEl = this.$refs.promptEditor;
      const prompt = String(this.generatedPrompt || "").trim();
      if (!prompt) {
        ProcessMaker.alert(this.$t("There is no prompt to copy yet."), "warning");
        return;
      }

      const onSuccess = () => {
        this.promptCopied = true;
      };

      const onManual = () => {
        this.focusPromptEditor({ selectAll: true });
        ProcessMaker.alert(
          this.$t("Copy failed. The prompt is selected — press Cmd+C or Ctrl+C."),
          "warning",
        );
      };

      const mount = this.$el.closest(".modal-body") || this.$el;
      copyPromptToClipboard(prompt, { mount, previewEl })
        .then(onSuccess)
        .catch(onManual);
    },
  },
};
</script>

<style lang="scss" scoped>
.ai-studio-mcp-shell {
  position: relative;
  padding: 0.5rem 0.25rem 0;
  text-align: left;
}

.ai-studio-mcp-shell--embedded {
  padding: 0;
}

.ai-studio-mcp-compose__headline--embedded {
  margin: 0 0 0.35rem 0;
  font-size: 1.0625rem;
  font-weight: 700;
  color: #1a1a1a;
}

.ai-studio-mcp-plugin-setup {
  margin-top: 1rem;
  padding: 1rem 1.1rem;
  border: 1px solid #e5e7eb;
  border-radius: 12px;
  background: #fafbfc;
}

.ai-studio-mcp-plugin-setup__hint {
  margin: 0 0 0.85rem 0;
  font-size: 0.8125rem;
  line-height: 1.45;
  color: #6b7280;
}

.ai-studio-mcp-plugin-setup__label {
  display: block;
  margin-bottom: 0.35rem;
  font-size: 0.8125rem;
  font-weight: 600;
  color: #374151;
}

.ai-studio-mcp-compose__create-lede {
  margin: -0.35rem 2rem 1.1rem 0;
  font-size: 0.875rem;
  line-height: 1.45;
  color: #526078;
  max-width: 40rem;
}

.ai-studio-mcp-compose__embedded-lede {
  margin: 0 0 1rem 0;
  font-size: 0.8125rem;
  line-height: 1.45;
  color: #526078;
  max-width: 40rem;
}

.ai-studio-mcp-shell--embedded .ai-studio-mcp-composer {
  min-height: 9rem;
  border-radius: 10px;
  box-shadow: none;
}

.ai-studio-mcp-shell--embedded .ai-studio-mcp-compose__headline {
  margin-bottom: 0.5rem;
}

.ai-studio-mcp-shell--embedded .ai-studio-mcp-preview__lede {
  margin-right: 0;
}

.ai-studio-mcp-compose,
.ai-studio-mcp-preview {
  padding-top: 0;
}

.ai-studio-mcp-compose__close {
  position: absolute;
  top: -0.15rem;
  right: -0.35rem;
  color: #8a94a6;
  padding: 0.35rem 0.5rem;
  font-size: 1.1rem;
  line-height: 1;
  border-radius: 8px;

  &:hover {
    color: #42526e;
    background: #f4f6f9;
    text-decoration: none;
  }
}

.ai-studio-mcp-compose__headline {
  display: flex;
  align-items: center;
  gap: 0.55rem;
  margin: 0 2rem 1rem 0;
  font-size: clamp(1.5rem, 4vw, 2rem);
  font-weight: 600;
  color: #1a1a1a;
  line-height: 1.25;
  letter-spacing: -0.02em;
}

.ai-studio-mcp-compose__context {
  font-size: 0.875rem;
  color: #333;
  margin-bottom: 1.5rem;
  line-height: 1.5;
}

.ai-studio-mcp-compose__context-badge {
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

.ai-studio-mcp-composer {
  display: flex;
  flex-direction: column;
  min-height: 11rem;
  padding: 1.15rem 1.25rem 0.9rem;
  border: 1px solid #d8dee9;
  border-radius: 1.25rem;
  background: #fff;
  box-shadow:
    0 4px 6px rgba(16, 24, 40, 0.04),
    0 16px 40px rgba(21, 114, 194, 0.07);
  transition: border-color 0.15s ease, box-shadow 0.15s ease;

  &.is-focused {
    border-color: #9ec5e8;
    box-shadow:
      0 0 0 3px rgba(21, 114, 194, 0.12),
      0 16px 40px rgba(21, 114, 194, 0.1);
  }
}

.ai-studio-mcp-composer__body {
  flex: 1 1 auto;
  min-height: 5.5rem;
}

.ai-studio-mcp-composer__input {
  display: block;
  width: 100%;
  min-width: 0;
  border: none;
  outline: none;
  resize: none;
  overflow-x: hidden;
  overflow-y: hidden;
  font-size: 1.0625rem;
  line-height: 1.5;
  padding: 0;
  min-height: 5.5rem;
  max-height: min(45vh, 400px);
  background: transparent;
  color: #1f2a3d;
  white-space: pre-wrap;
  overflow-wrap: anywhere;
  word-break: break-word;

  &::placeholder {
    color: #8a94a6;
  }
}

.ai-studio-mcp-composer__footer {
  display: flex;
  align-items: center;
  justify-content: space-between;
  flex-shrink: 0;
  margin-top: 0.35rem;
  padding-top: 0.15rem;
}

.ai-studio-mcp-composer__icon-btn {
  flex-shrink: 0;
  width: 2.5rem;
  height: 2.5rem;
  border: 1px solid #e2e8f0;
  border-radius: 50%;
  background: #f8fafc;
  color: #556271;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  font-size: 1rem;
  transition: background 0.15s ease, color 0.15s ease, border-color 0.15s ease;

  &:hover {
    background: #eef5fc;
    border-color: #c8ddf5;
    color: #1572c2;
  }

  &.ai-studio-mcp-composer__submit.is-ready {
    border-color: transparent;
    background: #1572c2;
    color: #fff;
    box-shadow: 0 4px 12px rgba(21, 114, 194, 0.35);

    &:hover:not(:disabled) {
      background: #1261a8;
    }
  }

  &.ai-studio-mcp-composer__submit.is-listening {
    border-color: transparent;
    background: #dc3545;
    color: #fff;

    &:hover:not(:disabled) {
      background: #c82333;
    }
  }

  &:disabled {
    opacity: 0.45;
    cursor: not-allowed;
  }
}

.ai-studio-mcp-compose__hint {
  font-size: 0.75rem;
  color: #9ca3af;
  margin: 0.75rem 0 0 0.35rem;
}

.ai-studio-mcp-attachment-chips {
  display: flex;
  flex-wrap: wrap;
  gap: 0.35rem;
  margin-top: 0.75rem;
  padding-left: 0.25rem;
}

.ai-studio-mcp-attachment-chip {
  display: inline-flex;
  align-items: center;
  font-size: 0.8rem;
  padding: 0.25rem 0.5rem;
  border-radius: 999px;
  background: #f3f4f6;
  color: #374151;
}

.ai-studio-mcp-attachment-chip__remove {
  border: none;
  background: transparent;
  color: #9ca3af;
  margin-left: 0.35rem;
  padding: 0;
  line-height: 1;
  font-size: 0.7rem;

  &:hover {
    color: #374151;
  }
}

.ai-studio-mcp-improvement-types {
  margin-top: 1rem;
}

.ai-studio-mcp-suggestions {
  display: flex;
  flex-wrap: wrap;
  gap: 0.5rem;
  margin-top: 1.25rem;
}

.ai-studio-mcp-suggestion-chip {
  border: 1px solid #e2e8f0;
  border-radius: 999px;
  background: #fff;
  color: #42526e;
  font-size: 0.875rem;
  font-weight: 500;
  padding: 0.45rem 1rem;
  line-height: 1.2;
  transition: background 0.15s ease, border-color 0.15s ease, color 0.15s ease;

  &:hover {
    background: #f7f9fc;
    border-color: #c8ddf5;
    color: #1572c2;
  }

  &.is-active {
    border-color: #1572c2;
    background: #eef5fc;
    color: #1572c2;
  }
}

.ai-studio-mcp-suggestion-chip--options {
  display: inline-flex;
  align-items: center;
  gap: 0.35rem;
  border-style: dashed;
  border-color: #93c5fd;
  background: linear-gradient(180deg, #f8fbff 0%, #eef5fc 100%);
  color: #0f5a9e;
  padding-right: 0.75rem;

  &:hover {
    border-style: dashed;
    border-color: #1572c2;
    background: #eef5fc;
    color: #0f5a9e;
  }

  &.is-active {
    border-style: solid;
  }
}

.ai-studio-mcp-suggestion-chip__sparkles {
  width: 1rem;
  height: 1rem;
  flex-shrink: 0;
}

.ai-studio-mcp-suggestion-chip__options-label {
  font-weight: 600;
}

.ai-studio-mcp-suggestion-chip__chevron {
  font-size: 0.65rem;
  margin-left: 0.1rem;
  opacity: 0.85;
  transition: transform 0.15s ease;

  &.is-open {
    transform: rotate(180deg);
  }
}

.ai-studio-mcp-more-panel {
  margin-top: 1rem;
  padding: 1rem;
  border: 1px solid #e5e7eb;
  border-radius: 12px;
  background: #fafafa;
}

.ai-studio-mcp-more-panel__section {
  & + & {
    margin-top: 1rem;
    padding-top: 1rem;
    border-top: 1px solid #e5e7eb;
  }
}

.ai-studio-mcp-more-panel__label {
  font-size: 0.8rem;
  font-weight: 600;
  color: #6b7280;
  text-transform: uppercase;
  letter-spacing: 0.04em;
  margin-bottom: 0.5rem;
}

.ai-studio-mcp-compose__footer {
  margin-top: 1.25rem;
  padding-top: 1.15rem;
  border-top: 1px solid #e8ecf2;
  display: flex;
  justify-content: flex-end;
}

.ai-studio-mcp-compose__cancel-btn {
  margin: 0;
  padding: 0.5rem 1.15rem;
  border: 1px solid #d0d7e2;
  border-radius: 8px;
  background: #fff;
  color: #556271;
  font-size: 0.875rem;
  font-weight: 500;
  line-height: 1.25;
  text-transform: none;
  letter-spacing: normal;
  cursor: pointer;
  transition: background 0.12s ease, border-color 0.12s ease;

  &:hover {
    background: #f4f6f9;
    border-color: #b8c4d4;
    color: #42526e;
  }

  &:focus {
    outline: none;
    box-shadow: 0 0 0 2px rgba(21, 114, 194, 0.25);
  }
}

.ai-studio-mcp-preview__lede {
  font-size: 0.9375rem;
  color: #6b7280;
  margin: -0.5rem 2rem 1.25rem 0;
  line-height: 1.5;
}

.ai-studio-mcp-prompt-card {
  border: 1px solid #e5e7eb;
  border-radius: 16px;
  background: #fafbfc;
  box-shadow: 0 2px 12px rgba(0, 0, 0, 0.04);
  overflow: hidden;
}

.ai-studio-mcp-prompt-card__editor {
  display: block;
  box-sizing: border-box;
  width: 100%;
  min-height: min(42vh, 360px);
  max-height: min(50vh, 420px);
  margin: 0;
  padding: 1.15rem 1.25rem;
  overflow: auto;
  resize: vertical;
  border: none;
  font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace;
  font-size: 0.8125rem;
  line-height: 1.55;
  color: #1f2937;
  background: transparent;

  &:focus {
    outline: none;
    box-shadow: inset 0 0 0 2px rgba(21, 114, 194, 0.35);
    border-radius: 12px;
  }
}

.ai-studio-mcp-preview__actions {
  margin-top: 1.25rem;
  text-align: center;
  display: flex;
  flex-wrap: wrap;
  align-items: center;
  justify-content: center;
  gap: 0.35rem 1rem;
}

.ai-studio-mcp-preview__copy {
  display: inline-flex;
  align-items: center;
  justify-content: center;
  border: none;
  border-radius: 999px;
  padding: 0.65rem 1.75rem;
  font-size: 0.9375rem;
  font-weight: 600;
  text-transform: none;
  letter-spacing: normal;
  color: #fff;
  background: #1572c2;
  box-shadow: 0 4px 14px rgba(21, 114, 194, 0.35);
  transition: background 0.15s ease, transform 0.1s ease;

  &:hover {
    background: #1261a8;
  }

  &:active {
    transform: scale(0.98);
  }
}

.ai-studio-mcp-preview__actions .btn-link {
  margin: 0;
  color: #6b7280;
  text-transform: none;
  font-weight: 500;
}

</style>
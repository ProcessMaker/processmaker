<template>
  <div class="form-group">
    <label>{{ $t(label) }}</label>
    <multiselect
      ref="screen-select"
      v-model="content"
      :aria-label="$t(label)"
      :class="{ 'is-invalid': error }"
      :internal-search="false"
      :loading="loading"
      :multiple="false"
      :options="screens"
      :placeholder="placeholder || $t('type here to search')"
      :required="required"
      :searchable="true"
      :show-labels="false"
      label="title"
      track-by="id"
      :name="name"
      @open="load()"
      @search-change="load"
    >
      <template #noResult>
        {{ $t("No elements found. Consider changing the search query.") }}
      </template>
      <template #noOptions>
        {{ $t("No Data Available") }}
      </template>
    </multiselect>
    <div
      v-if="error"
      class="invalid-feedback"
      role="alert"
    >
      <div>{{ error }}</div>
    </div>
    <small
      v-if="helper"
      class="form-text text-muted"
    >{{ $t(helper) }}</small>
    <modeler-asset-quick-create
      v-if="!content?.id"
      :screen-select-id="uniqId"
      :screen-type="params.type"
      label="screen"
      @asset="processAssetCreation"
    />
    <a
      v-if="canOpenScreen"
      :href="`/designer/screen-builder/${content.id}/edit`"
      target="_blank"
    >
      {{ $t("Open Screen") }}
      <i class="ml-1 fas fa-external-link-alt" />
    </a>
  </div>
</template>

<script>
import { uniqueId } from "lodash";
import ModelerAssetQuickCreate from "./ModelerAssetQuickCreate.vue";
import "@processmaker/vue-multiselect/dist/vue-multiselect.min.css";

export default {
  components: {
    ModelerAssetQuickCreate,
  },
  props: [
    "value",
    "modelValue",
    "label",
    "helper",
    "params",
    "required",
    "placeholder",
    "defaultKey",
    "name",
  ],
  emits: ["input", "update:modelValue"],
  data() {
    return {
      content: "",
      loading: false,
      screens: [],
      error: null,
      localValue: this.value ?? this.modelValue,
      uniqId: uniqueId("screen-select-"),
    };
  },
  computed: {
    boundValue() {
      const current = this.value ?? this.modelValue;
      return current === undefined || current === null ? "" : current;
    },
    canOpenScreen() {
      return Boolean(this.content && this.content.id && this.isEditableScreen(this.content));
    },
  },
  watch: {
    content: {
      handler() {
        this.validate();
        let selected = "";
        if (this.content) {
          this.error = "";
          selected = this.content.id;
          // List payloads can omit a broken category relation; reload so Open Screen
          // is decided from the screen detail, including system categories.
          if (!this.loading && !Object.prototype.hasOwnProperty.call(this.content, "category")) {
            this.loadScreen(this.content.id);
          }
        }
        this.emitSelection(selected);
      },
    },
    boundValue: {
      handler() {
        // Load selected item.
        if (this.boundValue) {
          if (!(this.content && String(this.content.id) === String(this.boundValue))) {
            this.loadScreen(this.boundValue);
          }
        } else {
          this.content = "";
        }
      },
    },
  },
  mounted() {
    this.validate();
    // The registered multiselect does not emit "open", so load the list up front.
    this.load();
    if (this.boundValue) {
      this.loadScreen(this.boundValue);
    }
    this.setDefault();
  },
  methods: {
    emitSelection(selected) {
      this.$emit("input", selected);
      this.$emit("update:modelValue", selected);
    },
    includesWithCategory(include) {
      const includes = new Set(
        String(include || "")
          .split(",")
          .map((value) => value.trim())
          .filter(Boolean),
      );

      includes.add("category");

      return Array.from(includes).join(",");
    },
    isEditableScreen(screen) {
      const isSystem = (value) => value === true || value === 1 || value === "1";
      if (!screen || isSystem(screen.is_system) || isSystem(screen.category?.is_system)) {
        return false;
      }
      // A categorized screen whose category did not load is not safe to open.
      if (screen.screen_category_id && !screen.category) {
        return false;
      }
      return true;
    },
    type() {
      if (this.params && this.params.type) {
        return this.params.type;
      }
      return "FORM";
    },
    interactive() {
      if (this.params && this.params.interactive) {
        return this.params.interactive;
      }
      return false;
    },
    /**
     * Loads the screen
     * @param {Object} value - Screen
     */
    loadScreen(value) {
      this.loading = true;
      ProcessMaker.apiClient
        .get(`screens/${value}`, {
          params: {
            include: "category",
          },
        })
        .then(({ data }) => {
          this.loading = false;
          this.content = data;
        })
        .catch((error) => {
          this.loading = false;
          if (error.response.status === 404) {
            this.content = "";
            this.error = this.$t("Selected screen not found");
          }
        });
    },
    /**
     *
     * @param {Object=} filter - The filters to apply for the GET request
     * @returns {Promise<void>}
     */
    async load(filter) {
      const params = {
        type: this.type(),
        interactive: this.interactive(),
        include_system: 1,
        include: this.includesWithCategory(this.params?.include),
        order_direction: "asc",
        status: "active",
        selectList: true,
        filter: typeof filter === "string" ? filter : "",
        per_page: 100,
        ...this.params,
      };
      this.loading = true;
      try {
        const screens = [];
        let page = 1;
        let lastPage = 1;

        do {
          const { data } = await ProcessMaker.apiClient.get(
            "screens?exclude=config",
            { params: { ...params, page } },
          );
          screens.push(...(data.data || []));
          lastPage = data.meta?.last_page || 1;
          page += 1;
        } while (page <= lastPage);

        this.screens = screens;
      } catch (err) {
        console.error("There was a problem getting the screens", err);
      } finally {
        this.loading = false;
      }
    },
    setDefault() {
      if (!this.defaultKey || this.boundValue) {
        // No need to set a default
        return;
      }

      ProcessMaker.apiClient
        .get("screens", {
          params: {
            key: this.defaultKey,
            include_system: 1,
            include: "category",
            order_by: "id",
            order_direction: "ASC",
            per_page: 1,
          },
        })
        .then(({ data }) => {
          const [screen] = data.data;
          this.content = screen;
        });
    },
    /**
     * @param {Object} data - The response we get from the emitter
     * @param {string} data.asset - the screen
     * @param {string} data.assetType - The Asset type, ex: screen
     * @param {string} data.screenSelectId - Identifier for the screen select component that started the call
     */
    processAssetCreation({ asset, assetType, screenSelectId }) {
      if (assetType === "screen" && this.uniqId === screenSelectId) {
        this.loadScreen(asset.id);
      }
    },
    validate() {
      if (!this.required || (this.boundValue && this.boundValue !== undefined)) {
        return;
      }

      this.error = this.$t("A screen selection is required");
    },
  },
};
</script>

<template>
  <b-modal
    ref="ModalEditColumn"
    size="lg"
    class="modal-dialog modal-dialog-centered"
    hide-footer
    scrollable
    :title="title"
  >
    <div class="modal-content-custom">
      <column-chooser
        v-model="draft.currentColumns"
        :available-columns="draft.availableColumns"
        :default-columns="draft.defaultColumns"
        :data-columns="draft.dataColumns"
      >
        <template #title1>
          <small class="form-text text-muted">
            <a
              href="#"
              @click.prevent="$refs['ModalEditColumn'].hide()"
            >
              <i class="fp-arrow-left" />
              {{ $t("Go back to Launchpad Settings") }}
            </a>
          </small>
        </template>
        <template #footer>
          <b-button
            variant="outline-secondary"
            class="mr-1"
            @click="$refs['ModalEditColumn'].hide()"
          >
            {{ $t("Cancel and go back") }}
          </b-button>
          <b-button
            variant="secondary"
            @click="saveColumns"
          >
            {{ $t("Save columns") }}
          </b-button>
        </template>
      </column-chooser>
    </div>
  </b-modal>
</template>

<script>
import cloneDeep from "lodash/cloneDeep";
import ColumnChooser from "./ColumnChooser.vue";

export default {
  components: {
    ColumnChooser,
  },
  props: {
    dataColumns: {
      type: Object,
      default: () => {},
    },
    type: {
      type: String,
      default: () => "",
    },
  },
  data() {
    return {
      draft: this.emptyDraft(),
      draftBaseline: "",
    };
  },
  computed: {
    columns() {
      return this.dataColumns;
    },
    title() {
      return this.type === "tasks" ? this.$t("Edit Task Column") : this.$t("Edit Case Column");
    },
  },
  watch: {
    dataColumns: {
      deep: true,
      handler() {
        if (this.draftMatchesBaseline()) {
          this.resetDraft();
        }
      },
    },
  },
  methods: {
    emptyDraft() {
      return {
        currentColumns: [],
        availableColumns: [],
        defaultColumns: [],
        dataColumns: [],
      };
    },
    draftMatchesBaseline() {
      return JSON.stringify(this.draft.currentColumns || []) === this.draftBaseline;
    },
    resetDraft() {
      this.draft = cloneDeep({
        ...this.emptyDraft(),
        ...(this.dataColumns || {}),
      });
      this.draftBaseline = JSON.stringify(this.draft.currentColumns || []);
    },
    showModal() {
      this.resetDraft();
      this.$refs.ModalEditColumn.show();
    },
    saveColumns() {
      this.$emit("updateColumns", cloneDeep(this.draft.currentColumns), this.type);
      this.draftBaseline = JSON.stringify(this.draft.currentColumns || []);
      this.$refs.ModalEditColumn.hide();
    },
  },
};
</script>

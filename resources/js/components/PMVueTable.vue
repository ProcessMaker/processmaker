<template>
  <div class="pm-vue-table">
    <div
      v-if="loading"
      class="pm-vue-table-loading"
      :class="loadingClass"
      role="status"
      aria-live="polite"
    >
      <slot name="loading">
        {{ loadingText }}
      </slot>
    </div>

    <table
      :class="tableClass"
      :aria-busy="loading ? 'true' : 'false'"
    >
      <caption v-if="caption">
        {{ caption }}
      </caption>
      <thead :class="tableHeaderClass">
        <tr>
          <th
            v-for="field in normalizedFields"
            :key="field.key"
            :class="headerClass(field)"
            :scope="field.scope"
            :aria-sort="ariaSort(field)"
            @click="field.sortable ? sort(field) : null"
          >
            <slot
              :name="`header-${field.key}`"
              :field="field"
            >
              {{ field.title }}
            </slot>
            <span
              v-if="field.sortable"
              class="pm-vue-table-sort-icon"
              aria-hidden="true"
            >
              <i
                v-if="isCssIcon(sortIcon(field))"
                :class="sortIcon(field)"
              />
              <template v-else>
                {{ sortIcon(field) }}
              </template>
            </span>
          </th>
        </tr>
      </thead>

      <tbody :class="tableBodyClass">
        <tr
          v-for="(row, rowIndex) in rows"
          :key="rowKey(row, rowIndex)"
          :class="getRowClass(row, rowIndex)"
          @click="selectRow(row, rowIndex, $event)"
          @dblclick="$emit('vuetable:row-dblclicked', row, rowIndex, $event)"
        >
          <td
            v-for="field in normalizedFields"
            :key="`${rowKey(row, rowIndex)}-${field.key}`"
            :class="field.dataClass"
          >
            <slot
              v-if="field.slot"
              :name="field.slot"
              :row-data="row"
              :row="row"
              :row-index="rowIndex"
              :field="field"
            />
            <slot
              v-else
              :name="`cell-${field.key}`"
              :row-data="row"
              :row="row"
              :row-index="rowIndex"
              :field="field"
            >
              <!-- Formatters may intentionally return HTML, matching vuetable-2. -->
              <!-- eslint-disable-next-line vue/no-v-html -->
              <span v-html="renderCell(row, field, rowIndex)" />
            </slot>
          </td>
        </tr>
        <tr v-if="!loading && rows.length === 0">
          <td
            :colspan="Math.max(normalizedFields.length, 1)"
            class="pm-vue-table-empty"
          >
            <slot name="no-data">
              {{ noDataTemplate }}
            </slot>
          </td>
        </tr>
      </tbody>
    </table>

    <nav
      v-if="showPagination && pagination.totalPages > 0"
      class="pm-vue-table-pagination"
      :aria-label="paginationLabel"
    >
      <button
        type="button"
        class="btn btn-light btn-sm"
        :disabled="pagination.currentPage <= 1 || loading"
        @click="changePage(pagination.currentPage - 1)"
      >
        {{ previousLabel }}
      </button>
      <span class="mx-2">
        {{ pagination.currentPage }} / {{ pagination.totalPages }}
      </span>
      <button
        type="button"
        class="btn btn-light btn-sm"
        :disabled="pagination.currentPage >= pagination.totalPages || loading"
        @click="changePage(pagination.currentPage + 1)"
      >
        {{ nextLabel }}
      </button>
    </nav>
  </div>
</template>

<script>
const defaultCss = {
  tableClass: "table table-hover table-responsive-lg text-break mb-0",
  tableHeaderClass: "",
  tableBodyClass: "",
  ascendingIcon: "▴",
  descendingIcon: "▾",
  sortableIcon: "↕",
};

const defaultPagination = {
  currentPage: 1,
  totalPages: 0,
  perPage: 15,
  total: 0,
  from: 0,
  to: 0,
};

export default {
  name: "PMVueTable",

  props: {
    apiMode: {
      type: Boolean,
      default: true,
    },
    data: {
      type: [Array, Object],
      default: () => [],
    },
    dataManager: {
      type: Function,
      default: null,
    },
    fields: {
      type: Array,
      default: () => [],
    },
    sortOrder: {
      type: Array,
      default: () => [],
    },
    dataPath: {
      type: String,
      default: "data",
    },
    paginationPath: {
      type: String,
      default: "meta",
    },
    trackBy: {
      type: String,
      default: "id",
    },
    css: {
      type: Object,
      default: () => ({}),
    },
    noDataTemplate: {
      type: String,
      default: "No data available",
    },
    loadingText: {
      type: String,
      default: "Loading...",
    },
    caption: {
      type: String,
      default: "",
    },
    rowClass: {
      type: [String, Function],
      default: "",
    },
    showPagination: {
      type: Boolean,
      default: false,
    },
    paginationLabel: {
      type: String,
      default: "Pagination",
    },
    previousLabel: {
      type: String,
      default: "Previous",
    },
    nextLabel: {
      type: String,
      default: "Next",
    },
  },

  emits: [
    "vuetable:pagination-data",
    "vuetable:loading",
    "vuetable:loaded",
    "vuetable:row-clicked",
    "vuetable:row-dblclicked",
    "vuetable:row-selected",
    "vuetable:sort-changed",
    "vuetable-pagination:change-page",
  ],

  data() {
    return {
      loading: false,
      localData: this.data,
      pagination: { ...defaultPagination },
      activeSortOrder: this.sortOrder.map((sort) => ({ ...sort })),
      lastRequest: 0,
    };
  },

  computed: {
    mergedCss() {
      return { ...defaultCss, ...this.css };
    },
    tableClass() {
      return this.mergedCss.tableClass;
    },
    tableHeaderClass() {
      return this.mergedCss.tableHeaderClass;
    },
    tableBodyClass() {
      return this.mergedCss.tableBodyClass;
    },
    loadingClass() {
      return this.mergedCss.loadingClass || "";
    },
    rows() {
      const source = this.apiMode ? this.localData : this.data;
      return Array.isArray(source) ? source : this.getValue(source, this.dataPath, []);
    },
    normalizedFields() {
      return this.fields.map((field, index) => {
        const normalized = typeof field === "string"
          ? { name: field, title: field }
          : { ...field };
        const name = normalized.name || normalized.field || `field-${index}`;
        const slot = name.startsWith("__slot:")
          ? name.replace("__slot:", "")
          : normalized.slot;

        return {
          ...normalized,
          key: normalized.field || slot || name,
          name,
          title: typeof normalized.title === "function"
            ? normalized.title()
            : (normalized.title ?? (slot ? "" : name)),
          slot,
          sortable: normalized.sortable !== false
            && Boolean(normalized.sortField || normalized.field || name),
          sortField: normalized.sortField || normalized.field || name,
          scope: normalized.scope || "col",
        };
      });
    },
  },

  watch: {
    data: {
      deep: true,
      handler(value) {
        if (!this.apiMode) {
          this.localData = value;
          this.updatePagination(value);
        }
      },
    },
    sortOrder: {
      deep: true,
      handler(value) {
        this.activeSortOrder = value.map((sort) => ({ ...sort }));
      },
    },
  },

  mounted() {
    if (this.apiMode && this.dataManager) {
      this.reload();
      return;
    }

    this.localData = this.data;
    this.updatePagination(this.data);
  },

  methods: {
    getValue(object, path, fallback = "") {
      if (!object || !path) return fallback;
      return path.split(".").reduce((value, key) => value?.[key], object) ?? fallback;
    },

    rowKey(row, rowIndex) {
      return this.getValue(row, this.trackBy, rowIndex);
    },

    headerClass(field) {
      return [
        field.titleClass,
        field.headerClass,
        field.sortable ? "sortable" : "",
      ];
    },

    ariaSort(field) {
      const active = this.activeSortOrder.find((sort) => (
        (sort.sortField || sort.field) === field.sortField
      ));
      if (!active) return "none";
      return active.direction === "desc" ? "descending" : "ascending";
    },

    sortIcon(field) {
      const active = this.activeSortOrder.find((sort) => (
        (sort.sortField || sort.field) === field.sortField
      ));
      if (!active) return this.mergedCss.sortableIcon;
      return active.direction === "desc"
        ? this.mergedCss.descendingIcon
        : this.mergedCss.ascendingIcon;
    },

    sort(field) {
      const active = this.activeSortOrder.find((sort) => (
        (sort.sortField || sort.field) === field.sortField
      ));
      const direction = active?.direction === "asc" ? "desc" : "asc";
      this.activeSortOrder = [{
        field: field.field || field.name,
        sortField: field.sortField,
        direction,
      }];
      this.$emit("vuetable:sort-changed", this.activeSortOrder);

      if (this.dataManager) {
        this.reload();
      }
    },

    isCssIcon(icon) {
      return typeof icon === "string" && /\bfa[a-z]*\b/.test(icon);
    },

    findCallbackMethod(methodName) {
      const owners = [];
      let owner = this.$parent;
      while (owner) {
        owners.push(owner);
        owner = owner.$parent;
      }
      if (this.$root && !owners.includes(this.$root)) {
        owners.push(this.$root);
      }

      for (const candidate of owners) {
        const method = candidate?.[methodName]
          || candidate?.proxy?.[methodName]
          || candidate?.ctx?.[methodName];
        if (typeof method === "function") {
          return { owner: candidate.proxy || candidate, method };
        }
      }

      return null;
    },

    formatDateFallback(value, format) {
      if (!value) return "n/a";
      const formatter = window.moment;
      return typeof formatter === "function" ? formatter(value).format(format || "") : value;
    },

    resolveCallback(callback) {
      if (typeof callback === "function") {
        return callback;
      }

      // vuetable-2 accepted parent method names, including "method|arg" pipes.
      if (typeof callback === "string" && callback) {
        const [methodName, ...args] = callback.split("|");
        const resolved = this.findCallbackMethod(methodName);
        if (resolved) {
          return (value) => resolved.method.call(resolved.owner, value, ...args);
        }

        // Keep date columns readable if the listing mixin is not on $parent.
        if (methodName === "formatDate" || methodName === "formatDateUser") {
          return (value) => this.formatDateFallback(value, args[0]);
        }
      }

      return null;
    },

    renderCell(row, field, rowIndex) {
      let value = this.getValue(row, field.field || field.name, "");
      if (typeof field.formatter === "function") {
        value = field.formatter(value, row);
      }
      const callback = this.resolveCallback(field.callback);
      if (callback) {
        value = callback(value, row, rowIndex);
      }
      return value == null ? "" : value;
    },

    getRowClass(row, rowIndex) {
      if (typeof this.rowClass === "function") {
        return this.rowClass(row, rowIndex);
      }
      return this.rowClass;
    },

    selectRow(row, rowIndex, event) {
      const payload = { rowData: row, rowIndex, event };
      this.$emit("vuetable:row-clicked", row, rowIndex, event);
      this.$emit("vuetable:row-selected", payload);
    },

    updatePagination(source) {
      const meta = this.getValue(source, this.paginationPath, null);
      if (meta) {
        this.pagination = {
          ...defaultPagination,
          ...meta,
          totalPages: meta.total_pages ?? meta.last_page ?? 0,
          currentPage: meta.current_page ?? 1,
          perPage: meta.per_page ?? meta.perPage ?? 15,
        };
      }
      this.$emit("vuetable:pagination-data", this.pagination);
    },

    async reload() {
      if (!this.dataManager) return;
      this.lastRequest += 1;
      const requestId = this.lastRequest;
      this.loading = true;
      this.$emit("vuetable:loading", true);

      try {
        const result = await this.dataManager(
          this.activeSortOrder,
          this.pagination,
        );
        if (requestId !== this.lastRequest || result === undefined) return;
        this.localData = result;
        this.updatePagination(result);
        this.$emit("vuetable:loaded", result);
      } finally {
        if (requestId === this.lastRequest) {
          this.loading = false;
          this.$emit("vuetable:loading", false);
        }
      }
    },

    changePage(page) {
      if (page < 1 || (this.pagination.totalPages && page > this.pagination.totalPages)) {
        return;
      }
      this.pagination.currentPage = page;
      this.$emit("vuetable-pagination:change-page", page);
      this.$emit("vuetable:pagination-data", this.pagination);
      if (this.dataManager) this.reload();
    },

    setPaginationData(data) {
      this.pagination = {
        ...defaultPagination,
        ...data,
        totalPages: data.total_pages ?? data.last_page ?? 0,
        currentPage: data.current_page ?? 1,
        perPage: data.per_page ?? data.perPage ?? 15,
      };
      this.$emit("vuetable:pagination-data", this.pagination);
    },

    refresh() {
      return this.reload();
    },
  },
};
</script>

<style scoped>
.pm-vue-table th.sortable {
  cursor: pointer;
  user-select: none;
}

.pm-vue-table-sort-icon {
  margin-left: 0.25rem;
  opacity: 0.65;
}

.pm-vue-table-loading,
.pm-vue-table-empty {
  padding: 1rem;
  text-align: center;
}

.pm-vue-table-pagination {
  align-items: center;
  display: flex;
  justify-content: flex-end;
  margin-top: 0.75rem;
}
</style>

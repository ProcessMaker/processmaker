<template>
  <div class="w-100 d-flex my-2 px-2" v-if="tablePagination && tablePagination.last_page > 0">
    <div class="pt-1 mr-auto">
      <div
        v-if="tablePagination"
        class="pagination"
      >{{tablePagination.from + 1}} - {{tablePagination.to}} {{$t('of')}} {{tablePagination.total}} {{title}}</div>
      <div
        class="pagination"
        v-if="tablePagination && tablePagination.last_page < 1"
      >{{tablePagination.total}} {{title}}</div>
    </div>
    <div class="justify-content-end button-pagination">
      <div v-show="tablePagination" :class="css.wrapperClass" role="navigation" :aria-label="$t('Pagination')">
        <div
          @click="loadPage(1)"
          :class="['pagination-nav-item', css.linkClass, isOnFirstPage ? css.disabledClass : '']"
        >
          <i class="fas fa-angle-double-left"></i>
        </div>
        <div
          @click="loadPage('prev')"
          :class="['pagination-nav-item', css.linkClass, isOnFirstPage ? css.disabledClass : '']"
        >
          <i class="fas fa-angle-left"></i>
        </div>
        <template v-if="notEnoughPages">
          <template v-for="n in totalPage" :key="n">
            <div
              @click="loadPage(n)"
              :class="['pagination-nav-item', css.pageClass, isCurrentPage(n) ? css.activeClass : '']"
              :aria-current="(isCurrentPage(n) ? $t('Page') : '')"
              v-html="n"
            ></div>
          </template>
        </template>
        <template v-else>
          <template v-for="n in windowSize" :key="windowStart + n - 1">
            <div
              @click="loadPage(windowStart+n-1)"
              :class="['pagination-nav-item', css.pageClass, isCurrentPage(windowStart+n-1) ? css.activeClass : '']"
              :aria-current="(isCurrentPage(windowStart+n-1) ? $t('Page') : '')"
              v-html="windowStart+n-1"
            ></div>
          </template>
        </template>
        <div
          @click="loadPage('next')"
          :class="['pagination-nav-item', css.linkClass, isOnLastPage ? css.disabledClass : '']"
        >
          <i class="fas fa-angle-right"></i>
        </div>
        <div
          @click="loadPage(totalPage)"
          :class="['pagination-nav-item', css.linkClass, isOnLastPage ? css.disabledClass : '']"
        >
          <i class="fas fa-angle-double-right"></i>
        </div>
        <select
          v-if="perPageSelectEnabled"
          v-model="perPage"
          class="pagination-nav-item pagination-nav-drop"
          :aria-label="$t('Per page')"
        >
          <option value="15">15</option>
          <option value="30">30</option>
          <option value="50">50</option>
        </select>
      </div>
    </div>
  </div>
</template>

<script>
export default {
  props: {
    perPageSelectEnabled: Boolean,
    single: {
      type: String,
      default: "",
    },
    plural: {
      type: String,
      default: "",
    },
    onEachSide: {
      type: Number,
      default: 2,
    },
    css: {
      type: Object,
      default: () => ({
        wrapperClass: "pagination",
        activeClass: "active",
        disabledClass: "disabled",
        pageClass: "pagination-nav-item",
        linkClass: "pagination-nav-item",
      }),
    },
  },
  data() {
    return {
      perPage: 15,
      tablePagination: null,
    };
  },
  computed: {
    totalPage() {
      return this.tablePagination?.last_page || 0;
    },
    isOnFirstPage() {
      return !this.tablePagination || this.tablePagination.current_page === 1;
    },
    isOnLastPage() {
      return !this.tablePagination
        || this.tablePagination.current_page === this.totalPage;
    },
    notEnoughPages() {
      return this.totalPage < (this.onEachSide * 2) + 4;
    },
    windowSize() {
      return this.onEachSide * 2 + 1;
    },
    windowStart() {
      if (!this.tablePagination || this.tablePagination.current_page <= this.onEachSide) {
        return 1;
      }
      if (this.tablePagination.current_page >= this.totalPage - this.onEachSide) {
        return this.totalPage - this.onEachSide * 2;
      }
      return this.tablePagination.current_page - this.onEachSide;
    },
    title() {
      if (this.tablePagination?.total === 1) {
        return this.single;
      }
      return this.plural;
    },
  },
  watch: {
    perPage(value) {
      this.$emit("changePerPage", value);
    },
  },
  methods: {
    loadPage(page) {
      this.$emit("vuetable-pagination:change-page", page);
    },
    isCurrentPage(page) {
      return Boolean(this.tablePagination) && page === this.tablePagination.current_page;
    },
    setPaginationData(data) {
      this.tablePagination = data;
    },
    resetData() {
      this.tablePagination = null;
    },
  },
};
</script>

<style lang="scss" scoped>
@import "../../../sass/variables";
.meta {
  font-size: 12px;
  color: #788793;
}
.meta {
  font-size: 12px;
  color: #788793;
}
.pagination-nav-item {
  background-color: $body-bg;
  width: 29px;
  height: 29px;
  margin: 1px;
  font-size: 12px;
  line-height: 29px;
  text-align: center;
  cursor: pointer;
  border-radius: 2px;
  color: #788793;
  &.active {
    background-color: #e9edf1;
  }
  &.disabled {
    cursor: not-allowed;
  }
  &:hover {
    background-color: white;
  }
}
.pagination-nav-drop {
  width: 40px;
}
</style>

<template>
  <div class="ellipsis-dropdown-content">
    <img
      v-if="action.image"
      :src="action.image"
      class="ellipsis-menu-action-image"
      :alt="''"
    >
    <i
      v-else
      class="pr-1 fa-fw"
      :class="action.icon"
    />
    <span :class="action.contentClass">
      {{ $t(action.content) }}
      <span
        v-if="action.value === mcpMenuValue"
        class="ai-studio-mcp-menu-new"
      >{{ $t("New") }}</span>
    </span>
  </div>
</template>

<script>
export default {
  name: "EllipsisMenuActionLabel",
  props: {
    action: {
      type: Object,
      required: true,
    },
    mcpMenuValue: {
      type: String,
      required: true,
    },
  },
};
</script>

<style lang="scss" scoped>
.ellipsis-dropdown-content {
  color: #42526e;
  font-size: 14px;
  margin-left: -15px;
}

.ellipsis-menu-action-image {
  width: 1.125rem;
  height: 1.125rem;
  margin-right: 0.35rem;
  margin-left: 0.05rem;
  vertical-align: -0.2em;
  object-fit: contain;
}

.ai-studio-mcp-menu-new {
  display: inline-block;
  font-size: 0.625rem;
  font-weight: 700;
  line-height: 1.2;
  text-transform: uppercase;
  letter-spacing: 0.05em;
  color: #1572c2;
  background: #eef5fc;
  padding: 0.12rem 0.35rem;
  border-radius: 4px;
  margin-left: 0.4rem;
  vertical-align: middle;
}

:deep(.ai-studio-mcp-menu-label) {
  color: #1572c2;
  font-weight: 500;
}
</style>
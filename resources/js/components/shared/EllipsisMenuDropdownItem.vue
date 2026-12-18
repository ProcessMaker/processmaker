<template>
  <b-dropdown-item
    :href="action.link ? resolvedLink : null"
    class="ellipsis-dropdown-item mx-auto"
    :data-test="action.dataTest"
    @click="handleClick"
  >
    <ellipsis-menu-action-label :action="action" :mcp-menu-value="mcpMenuValue" />
  </b-dropdown-item>
</template>

<script>
import EllipsisMenuActionLabel from "./EllipsisMenuActionLabel.vue";

export default {
  name: "EllipsisMenuDropdownItem",
  components: { EllipsisMenuActionLabel },
  props: {
    action: {
      type: Object,
      required: true,
    },
    data: {
      type: Object,
      default: null,
    },
    mcpMenuValue: {
      type: String,
      required: true,
    },
    resolveLink: {
      type: Function,
      required: true,
    },
  },
  computed: {
    resolvedLink() {
      return this.resolveLink(this.action, this.data);
    },
  },
  methods: {
    handleClick() {
      if (!this.action.link) {
        this.$emit("select", this.action, this.data);
      }
    },
  },
};
</script>

<style lang="scss" scoped>
.ellipsis-dropdown-item {
  border-radius: 4px;
  width: 95%;
}
</style>
<template>
  <div
    :id="id"
    class="collapse"
    :class="{ show: isOpen }"
    :style="isOpen ? null : { display: 'none' }"
  >
    <slot />
  </div>
</template>

<script>
export default {
  name: "BCollapse",
  inheritAttrs: false,
  props: {
    id: { type: String, default: null },
    visible: { type: Boolean, default: undefined },
    modelValue: { type: Boolean, default: undefined },
    accordion: { type: String, default: null },
    isNav: { type: [Boolean, String], default: false },
  },
  emits: ["update:visible", "update:modelValue", "input"],
  computed: {
    isOpen() {
      if (this.modelValue !== undefined) return Boolean(this.modelValue);
      if (this.visible !== undefined) return Boolean(this.visible);
      return this.isNav === true || this.isNav === "";
    },
  },
};
</script>

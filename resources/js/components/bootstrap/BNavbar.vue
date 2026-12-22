<template>
  <nav v-bind="$attrs">
    <slot />
  </nav>
</template>

<script>
export default {
  name: "BNavbar",
  inheritAttrs: false,
};
</script>

<template>
    <div>
        <vue-form-renderer
          v-model="localFormData"
          :config="screen.config"
          :computed="screen.computed"
          :custom-css="screen.custom_css"
          :watchers="screen.watchers"
        />
    </div>
</template>

<script>

  export default {
    props: ["screen", "formData"],
    data() {
      return {
        disabled: false,
      };
    },
    computed: {
      localFormData: {
        get() {
          return this.formData;
        },
        set(value) {
          this.$emit("input", value);
          this.$emit("update:formData", value);
        },
      },
    },
    methods: {},
    watch: {
      screen: {
        deep: true,
        handler() {
          this.disabled = false;
        }
      }
    }
  };
</script>

import { defineComponent, h, ref } from "vue";

export default defineComponent({
  name: "VuePassword",
  inheritAttrs: false,
  props: {
    modelValue: { type: String, default: "" },
    value: { type: String, default: "" },
    disabled: Boolean,
    disableToggle: Boolean,
  },
  emits: ["update:modelValue", "input", "change"],
  setup(props, { attrs, emit }) {
    const isVisible = ref(false);

    return () => h("input", {
      ...attrs,
      type: isVisible.value ? "text" : "password",
      value: props.modelValue || props.value,
      disabled: props.disabled,
      onInput: (event) => {
        emit("update:modelValue", event.target.value);
        emit("input", event);
      },
      onChange: (event) => emit("change", event),
    });
  },
});

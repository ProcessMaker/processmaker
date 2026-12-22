import { defineComponent, h } from "vue";

const Sketch = defineComponent({
  name: "SketchColorPicker",
  props: { value: { type: Object, default: () => ({ hex: "#000000" }) } },
  emits: ["input"],
  setup(props, { emit }) {
    return () => h("input", {
      type: "color",
      value: props.value.hex || "#000000",
      onInput: (event) => emit("input", {
        hex: event.target.value,
        rgba: { r: 0, g: 0, b: 0, a: 1 },
      }),
    });
  },
});

export { Sketch };
export default { Sketch };

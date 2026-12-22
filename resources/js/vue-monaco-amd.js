import { defineComponent, h } from "vue";
import {
  loader,
  VueMonacoDiffEditor,
  VueMonacoEditor,
} from "@guolao/vue-monaco-editor";

// Keep Monaco on the local AMD build already published for the app.
loader.config({
  paths: {
    vs: "/vendor/monaco-editor/min/vs",
  },
});

const loadAmdMonaco = () => new Promise((resolve, reject) => {
  const assignMonaco = () => {
    if (!window.monaco?.editor) {
      reject(new Error("Monaco editor API is unavailable"));
      return;
    }
    loader.config({ monaco: window.monaco });
    resolve(window.monaco);
  };

  if (window.monaco?.editor) {
    assignMonaco();
    return;
  }

  if (typeof window.require !== "function") {
    reject(new Error("Monaco loader is unavailable"));
    return;
  }

  window.require(["vs/editor/editor.main"], assignMonaco, reject);
});

const isDiffEditor = (value) => value === true || value === "" || value === "true";

/**
 * Vue 3-compatible replacement for the Vue 2 `vue-monaco` package.
 * Templates still use v-model, :value, diff-editor, and ref.getMonaco().
 */
export default defineComponent({
  name: "MonacoEditor",
  inheritAttrs: false,
  props: {
    modelValue: {
      type: String,
      default: undefined,
    },
    value: {
      type: String,
      default: undefined,
    },
    original: {
      type: String,
      default: "",
    },
    language: {
      type: String,
      default: undefined,
    },
    theme: {
      type: String,
      default: "vs",
    },
    options: {
      type: Object,
      default: () => ({}),
    },
    diffEditor: {
      type: [Boolean, String],
      default: false,
    },
  },
  emits: [
    "update:modelValue",
    "update:value",
    "input",
    "change",
    "mount",
    "editorDidMount",
  ],
  data() {
    return {
      editor: null,
      monacoReady: false,
      loadFailed: false,
    };
  },
  mounted() {
    loadAmdMonaco()
      .then(() => {
        this.monacoReady = true;
      })
      .catch(() => {
        this.loadFailed = true;
      });
  },
  computed: {
    resolvedValue() {
      if (this.modelValue !== undefined && this.modelValue !== null) {
        return this.modelValue;
      }
      return this.value ?? "";
    },
    isDiff() {
      return isDiffEditor(this.diffEditor);
    },
  },
  methods: {
    getMonaco() {
      return this.editor;
    },
    onMount(editor, monaco) {
      this.editor = editor;
      this.$emit("mount", editor, monaco);
      this.$emit("editorDidMount", editor, monaco);
    },
    onUpdate(nextValue) {
      this.$emit("update:modelValue", nextValue);
      this.$emit("update:value", nextValue);
      this.$emit("input", nextValue);
    },
    onChange(nextValue, event) {
      this.$emit("change", nextValue, event);
    },
  },
  render() {
    if (this.loadFailed) {
      return h("div", { class: "pm-monaco-editor", style: this.$attrs.style }, "load failed");
    }
    if (!this.monacoReady) {
      return h("div", { class: "pm-monaco-editor", style: this.$attrs.style }, "loading...");
    }

    const editorProps = {
      language: this.language,
      theme: this.theme,
      options: this.options,
      width: "100%",
      height: "100%",
      onMount: this.onMount,
    };

    const editor = this.isDiff
      ? h(VueMonacoDiffEditor, {
        ...editorProps,
        original: this.original,
        modified: this.resolvedValue,
      })
      : h(VueMonacoEditor, {
        ...editorProps,
        value: this.resolvedValue,
        "onUpdate:value": this.onUpdate,
        onChange: this.onChange,
      });

    return h("div", {
      ...this.$attrs,
      class: ["pm-monaco-editor", this.$attrs.class],
      style: [
        {
          width: "100%",
          height: "100%",
          minHeight: "inherit",
        },
        this.$attrs.style,
      ],
    }, [editor]);
  },
});

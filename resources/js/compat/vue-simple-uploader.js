import { defineComponent, h, provide, inject } from "vue";

const uploaderKey = Symbol("pm-uploader");

const Uploader = defineComponent({
  name: "Uploader",
  props: { options: { type: Object, default: () => ({}) } },
  emits: ["file-added", "file-success"],
  setup(props, { slots, emit, expose }) {
    const fileList = [];
    const addFile = (file) => {
      const wrapped = {
        id: `${Date.now()}-${file.name}`,
        file,
        fileType: file.type || `.${file.name.split(".").pop()}`,
        _prevProgress: 1,
      };
      fileList.splice(0, fileList.length, wrapped);
      emit("file-added", wrapped);
      if (!wrapped.ignored) emit("file-success", null, wrapped, null);
    };
    const api = { fileList, addFile };
    provide(uploaderKey, api);
    expose(api);
    return () => h("div", slots.default?.());
  },
});

const UploaderButton = defineComponent({
  name: "UploaderBtn",
  inheritAttrs: false,
  setup(_, { attrs, slots }) {
    const uploader = inject(uploaderKey);
    return () => h("label", attrs, [
      h("input", {
        type: "file",
        class: "d-none",
        accept: attrs.accept,
        onChange: (event) => {
          const file = event.target.files?.[0];
          if (file) uploader?.addFile(file);
        },
      }),
      slots.default?.(),
    ]);
  },
});

const UploaderList = defineComponent({
  name: "UploaderList",
  setup(_, { slots }) {
    const uploader = inject(uploaderKey);
    return () => slots.default?.({ fileList: uploader?.fileList || [] });
  },
});

const UploaderFile = defineComponent({
  name: "UploaderFile",
  props: { file: { type: Object, default: null } },
  setup(props) {
    return () => h("span", props.file?.file?.name || "");
  },
});

const UploaderDrop = defineComponent({
  name: "UploaderDrop",
  inheritAttrs: false,
  setup(_, { attrs, slots }) {
    return () => h("div", attrs, slots.default?.());
  },
});

const UploaderUnsupport = defineComponent({
  name: "UploaderUnsupport",
  setup() {
    return () => null;
  },
});

export default {
  Uploader,
  "uploader": Uploader,
  "uploader-btn": UploaderButton,
  "uploader-drop": UploaderDrop,
  "uploader-file": UploaderFile,
  "uploader-list": UploaderList,
  "uploader-unsupport": UploaderUnsupport,
};

export default {
  mounted() {
    this.onSettingEdit = (settingKey) => {
      if (this.setting?.key === settingKey && typeof this.onEdit === "function") {
        this.onEdit();
      }
    };
    ProcessMaker.EventBus.$on("setting-edit", this.onSettingEdit);
  },
  beforeUnmount() {
    if (this.onSettingEdit) {
      ProcessMaker.EventBus.$off("setting-edit", this.onSettingEdit);
    }
  },
  methods: {
    updateInputAndTransformed(value) {
      this.input = value == null ? "" : value;
      this.transformed = this.copy(this.input);
    },
    emitSaved(value) {
      const setting = this.copy(this.setting);
      setting.config = value;
      this.$emit("saved", setting);
    },
    copy(object) {
      if (object === undefined || object === null) {
        return object;
      }
      return JSON.parse(JSON.stringify(object));
    },
    trimmed(string) {
      if (string) {
        if (string.length > 48) {
          return `${string.slice(0, 48)}...`;
        }
        return string;
      }
      return "";
    },
    ui(key) {
      if (this.setting && this.setting.ui && this.setting.ui[key] !== undefined) {
        return this.setting.ui[key];
      }
      return null;
    },
    validateURL(url) {
      const pattern = /^(https:\/\/|http:\/\/)(\*\.)?([a-zA-Z0-9-]+\.)+[a-zA-Z]{2,}(:\d+)?$/;
      return pattern.test(url);
    },
  },
};

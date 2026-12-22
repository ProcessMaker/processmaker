/*
 * ProcessMaker's Bootstrap 4 component layer.
 *
 * The implementation is shared with the Vue 3 modeler package. Keeping this
 * adapter in the host gives every core app one registration point and avoids
 * reintroducing bootstrap-vue.
 */
import { installBootstrap as installModelerBootstrap } from "@pm-modeler-bootstrap";
import BModal from "../../../../../scripts/modeler/src/components/bootstrap/BModal.vue";
import BPopover from "../../../../../scripts/modeler/src/components/bootstrap/BPopover.vue";
import BDropdown from "../../../../../scripts/modeler/src/components/bootstrap/BDropdown.vue";
import { defineComponent, h, ref } from "vue";
import BCollapse from "./BCollapse.vue";

const createBootstrapElement = (name, tag, className = "") => defineComponent({
  name,
  inheritAttrs: false,
  setup(_, { attrs, slots }) {
    return () => h(tag, {
      ...attrs,
      class: [className, attrs.class],
    }, slots.default?.());
  },
});

const BNavItem = defineComponent({
  name: "BNavItem",
  inheritAttrs: false,
  setup(_, { attrs, slots }) {
    return () => h("li", { class: ["nav-item", attrs.class] }, [
      h("a", {
        ...attrs,
        class: ["nav-link", attrs.linkClasses || attrs["link-classes"], { active: attrs.active }],
      }, slots.default?.()),
    ]);
  },
});

const createModelValueInput = (name, type) => defineComponent({
  name,
  inheritAttrs: false,
  props: {
    modelValue: { type: [String, Number], default: "" },
    value: { type: [String, Number], default: "" },
  },
  emits: ["update:modelValue", "input", "change"],
  setup(props, { attrs, emit }) {
    return () => h("input", {
      ...attrs,
      type,
      value: props.modelValue || props.value,
      onInput: (event) => {
        emit("update:modelValue", event.target.value);
        emit("input", event);
      },
      onChange: (event) => emit("change", event),
    });
  },
});

const BNavbarToggle = defineComponent({
  name: "BNavbarToggle",
  inheritAttrs: false,
  setup(_, { attrs, slots }) {
    const expanded = ref(false);
    return () => h(
      "button",
      {
        ...attrs,
        type: attrs.type || "button",
        class: ["navbar-toggler", attrs.class],
        onClick: (event) => {
          expanded.value = !expanded.value;
          if (typeof attrs.onClick === "function") {
            attrs.onClick(event);
          }
        },
      },
      slots.default?.({ expanded: expanded.value }),
    );
  },
});

const BSidebar = defineComponent({
  name: "BSidebar",
  inheritAttrs: false,
  props: {
    modelValue: { type: Boolean, default: undefined },
    visible: { type: Boolean, default: true },
  },
  emits: ["update:modelValue", "update:visible", "hidden", "shown"],
  computed: {
    isVisible() {
      return this.modelValue === undefined ? this.visible : this.modelValue;
    },
  },
  render() {
    return h("aside", {
      ...this.$attrs,
      class: ["b-sidebar", this.$attrs.class],
      hidden: !this.isVisible,
    }, this.$slots.default?.());
  },
});

const BProgress = defineComponent({
  name: "BProgress",
  inheritAttrs: false,
  props: {
    value: { type: Number, default: 0 },
    max: { type: Number, default: 100 },
  },
  render() {
    const percentage = Math.min(100, Math.max(0, (this.value / this.max) * 100));
    return h("div", {
      ...this.$attrs,
      class: ["progress", this.$attrs.class],
      role: "progressbar",
      "aria-valuenow": this.value,
      "aria-valuemax": this.max,
    }, [
      h("div", {
        class: "progress-bar",
        style: { width: `${percentage}%` },
      }, this.$slots.default?.()),
    ]);
  },
});

const bootstrapComponents = {
  "b-navbar": createBootstrapElement("BNavbar", "nav", "navbar navbar-expand-lg navbar-light bg-light"),
  "b-navbar-brand": createBootstrapElement("BNavbarBrand", "a", "navbar-brand"),
  "b-navbar-nav": createBootstrapElement("BNavbarNav", "ul", "navbar-nav"),
  "b-navbar-toggle": BNavbarToggle,
  "b-nav": createBootstrapElement("BNav", "ul", "nav"),
  "b-nav-item": BNavItem,
  "b-nav-item-dropdown": createBootstrapElement("BNavItemDropdown", "li"),
  "b-sidebar": BSidebar,
  "b-carousel": createBootstrapElement("BCarousel", "div"),
  "b-carousel-slide": createBootstrapElement("BCarouselSlide", "div"),
  "b-progress": BProgress,
  "b-form": createBootstrapElement("BForm", "form"),
  "b-textarea": createBootstrapElement("BTextarea", "textarea"),
  "b-form-radio-group": createBootstrapElement("BFormRadioGroup", "fieldset"),
  "b-form-datepicker": createModelValueInput("BFormDatepicker", "date"),
  "b-form-timepicker": createModelValueInput("BFormTimepicker", "time"),
  "b-table-simple": createBootstrapElement("BTableSimple", "table"),
  "b-thead": createBootstrapElement("BThead", "thead"),
  "b-tbody": createBootstrapElement("BTbody", "tbody"),
  "b-tr": createBootstrapElement("BTr", "tr"),
  "b-th": createBootstrapElement("BTh", "th"),
  "b-td": createBootstrapElement("BTd", "td"),
};

const toast = (message, options = {}) => {
  if (typeof document === "undefined") return;
  const container = document.body;
  const element = document.createElement("div");
  element.className = `alert alert-${options.variant || "info"} position-fixed`;
  element.style.cssText = "top: 1rem; right: 1rem; z-index: 1090;";
  element.textContent = String(message);
  container.appendChild(element);
  window.setTimeout(() => element.remove(), options.autoHideDelay || 5000);
};

export function installBootstrap(app) {
  installModelerBootstrap(app);

  Object.entries(bootstrapComponents).forEach(([name, component]) => {
    if (!app.component(name)) app.component(name, component);
  });
  // Package installs can replace these with versions that break navbar actions.
  app.component("b-collapse", BCollapse);
  app.component("b-modal", BModal);
  app.component("b-popover", BPopover);
  app.component("b-dropdown", BDropdown);
  app.config.globalProperties.$bvToast = { toast };
}

export default {
  install: installBootstrap,
};

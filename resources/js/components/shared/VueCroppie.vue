<template>
  <div ref="croppieEl" class="vue-croppie" />
</template>

<script>
import Croppie from "croppie";
import "croppie/croppie.css";

export default {
  name: "VueCroppie",
  props: {
    viewport: {
      type: Object,
      default: () => ({ width: 100, height: 100, type: "square" }),
    },
    boundary: {
      type: Object,
      default: () => ({}),
    },
    enableOrientation: {
      type: Boolean,
      default: true,
    },
    enableResize: {
      type: Boolean,
      default: false,
    },
    showZoomer: {
      type: Boolean,
      default: true,
    },
    mouseWheelZoom: {
      type: Boolean,
      default: true,
    },
  },
  data() {
    return {
      croppie: null,
    };
  },
  mounted() {
    this.croppie = new Croppie(this.$refs.croppieEl, {
      viewport: this.viewport,
      boundary: this.boundary,
      enableOrientation: this.enableOrientation,
      enableResize: this.enableResize,
      showZoomer: this.showZoomer,
      mouseWheelZoom: this.mouseWheelZoom,
    });
  },
  beforeUnmount() {
    if (this.croppie) {
      this.croppie.destroy();
      this.croppie = null;
    }
  },
  methods: {
    bind(options) {
      if (!this.croppie) {
        return Promise.resolve();
      }

      return this.croppie.bind(options).then((result) => {
        this.$nextTick(() => this.refresh());
        return result;
      });
    },
    refresh() {
      if (this.croppie) {
        this.croppie.refresh();
      }
    },
    rotate(degrees) {
      if (this.croppie) {
        this.croppie.rotate(degrees);
      }
    },
    result(options, callback) {
      if (!this.croppie) {
        return Promise.resolve(null);
      }
      const promise = this.croppie.result(options);
      if (typeof callback === "function") {
        promise.then(callback);
      }
      return promise;
    },
  },
};
</script>

import Vue from "vue";
import TemplateAssetsView from "../components/templates/TemplateAssetsView.vue";

const app = window.mountPmApp({
  el: "#template-asset-manager",
  components: { TemplateAssetsView },
  props: [],
  data() {
    return {
      assets: [],
      name: "",
      responseId: "",
      request: {},
      redirectTo: "",
    };
  },
  mounted() {
    if (localStorage.getItem("templateAssetsState")) {
      const stateData = JSON.parse(localStorage.getItem("templateAssetsState"));
      this.name = stateData.name;
      this.assets = JSON.parse(stateData.assets);
      this.responseId = stateData.responseId;
      this.request = JSON.parse(stateData.request);
      this.redirectTo = stateData.redirectTo;
    }

    window.addEventListener("popstate", () => {
      window.location.href = "/processes";
    });
  },
});

export default app;

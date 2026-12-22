import Vue from "vue";
import ProcessMap from "./components/ProcessMap.vue";

window.addEventListener('load', () => {
  window.ProcessMaker.i18nPromise.then(() => {
    window.mountPmApp({
      render: (h) => h(ProcessMap, {
        props: {
          enableTooltip: (window.document
                            .getElementById("modeler-app")
                            .getAttribute("enable-tooltip") ?? "true") === "true",
          forDocumenting: (window.document
                            .getElementById("modeler-app")
                            .getAttribute("for-documenting") ?? "false") === "true",
        },
      }),
    }).$mount("#modeler-app");
  });
});
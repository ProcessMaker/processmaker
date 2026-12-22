import Vue from "vue";
import ScriptEditor from "./components/ScriptEditor";

window.mountPmApp({
  el: "#script-container",
  components: {
    ScriptEditor,
  },
});

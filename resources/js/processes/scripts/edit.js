import Vue from "vue";
import ScriptEditor from "./components/ScriptEditor";
import "../../mcp/bootstrapAiStudioMcpUi";

new Vue({
  el: "#script-container",
  components: {
    ScriptEditor,
  },
});

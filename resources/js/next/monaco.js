import MonacoEditor from "vue-monaco";
import { getGlobalVariable, setGlobalVariable } from "./globalVariables";

export default () => {
  const Vue = getGlobalVariable("Vue");
  Vue.component("MonacoEditor", MonacoEditor);
  Vue.component("monaco-editor", MonacoEditor);
  setGlobalVariable("VueMonaco", MonacoEditor);
};

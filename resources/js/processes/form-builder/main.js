import Vue from "vue";
import formBuilder from "./form";

// Bootstrap our Designer application
window.mountPmApp({
  el: "#form-container",
  components: { formBuilder },
});

import Vue from "vue";
import MobileTasks from "./components/MobileTasks.vue";
import FilterMobile from "../Mobile/FilterMobile.vue";
import FilterMixin from "../Mobile/FilterMixin";

window.mountPmApp({
  el: "#tasks-mobile",
  mixins: [FilterMixin],
  components: { MobileTasks, FilterMobile },
  data: {
    filter: "",
    pmql: "",
    status: [],
    fullPmql: "",
  },
});

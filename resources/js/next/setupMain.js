import * as vue from "vue";
import LegacyVueApp from "vue";
import GlobalStore from "../globalStore";
import moment from "moment-timezone";
import createEventBus from "./createEventBus";
import cookies from "./cookies";
import {
  setUses, setGlobalVariables, setGlobalPMVariables,
} from "./globalVariables";

import vuex from "./libraries/vuex";
import bootstrap from "./libraries/bootstrap";
import jquery from "./libraries/jquery";
import "./libraries/lodash";
import sharedComponents from "./libraries/sharedComponents";
import asyncComponents from "./components/index";
import ProcessesComponents from "./libraries/processesComponents";
import ProcessesCatalogueComponents from "./libraries/processesCatalogueComponents";
import ScriptsComponents from "./libraries/scriptsComponents";
import ScreensComponents from "./libraries/screensComponents";

import vueRouter from "./libraries/vueRouter";
import vueCookies from "./libraries/vueCookies";
import processmaker from "./config/processmaker";
import broadcast from "./libraries/broadcast";
import i18n from "./config/i18n";
import notifications from "./config/notifications";
import user from "./config/user";
import session from "./config/session";
import openAI from "./config/openAI";

export const setupMain = () => {
  // Blade templates still call `new Vue(...)`. window.Vue must be the
  // constructable adapter, while keeping the Vue 2 global registration API.
  window.Vue = LegacyVueApp;
  window.vue = vue;
  window.moment = moment;

  window.Vue.prototype.moment = moment;

  const eventBus = createEventBus();
  window.ProcessMaker = {
    ...(window.ProcessMaker || {}),
    EventBus: eventBus,
    events: eventBus,
    cookies,
    packages: window.packages,
  };

  // Vuex
  setUses(LegacyVueApp, vuex.use);
  GlobalStore.install(LegacyVueApp);

  // Bootstrap
  setGlobalVariables(bootstrap.global);

  // Jquery
  setGlobalVariables(jquery.global);

  // VueRouter
  setGlobalVariables(vueRouter.global);
  setGlobalPMVariables(vueRouter.pm);
  setUses(LegacyVueApp, vueRouter.use);

  // VueCookies
  setUses(LegacyVueApp, vueCookies.use);

  // INIT CONFIGURATION
  processmaker();
  broadcast();
  i18n();
  notifications();
  user();
  session();
  openAI();
  asyncComponents();

  // Initialize components asyncronously
  import("./config/accesibility");
  import("./layout/sidebar");
  import("./layout/navbar");
  
  window.dispatchEvent(new Event("app-bootstrapped"));
};

export default { };

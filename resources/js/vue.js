import {
  createApp,
  defineAsyncComponent,
  defineComponent,
  h,
  nextTick,
} from "vue/dist/vue.esm-bundler.js";
import { installBootstrap } from "./components/bootstrap";
import moment from "moment-timezone";

const globalComponents = {};
const globalDirectives = {};
const globalMixins = [];
const globalPlugins = [];
const liveApps = new Set();

const eventBusMethod = (method) => (...args) => {
  const bus = window.ProcessMaker?.EventBus || window.ProcessMaker?.events;
  return bus?.[method]?.(...args);
};

const vue2CompatibilityMixin = {
  beforeCreate() {
    // Vue 2 render functions receive createElement as the first argument.
    // Vue 3 calls render with the instance proxy, so expose $createElement.
    if (typeof this.$createElement !== "function") {
      this.$createElement = (...args) => h(...args);
    }
  },
  methods: {
    $set(target, key, value) {
      if (target && typeof target === "object") target[key] = value;
      return value;
    },
    $delete(target, key) {
      if (target && typeof target === "object") delete target[key];
    },
    $on: eventBusMethod("$on"),
    $off: eventBusMethod("$off"),
    $once: eventBusMethod("$once"),
  },
};

// Vue 2 render(h) receives createElement. Vue 3 calls render(instance).
const normalizeRender = (render) => {
  if (typeof render !== "function" || render.length !== 1 || render.__pmVue2Render) {
    return render;
  }

  const wrapped = function (maybeCreateElement, ...rest) {
    if (typeof maybeCreateElement === "function") {
      return render.call(this, maybeCreateElement, ...rest);
    }

    return render.call(this, this?.$createElement || h);
  };
  wrapped.__pmVue2Render = true;
  return wrapped;
};

const normalizeComponent = (component) => {
  if (
    component
    && typeof component === "object"
    && typeof component.render === "function"
    && component.render.length === 1
    && !component.render.__pmVue2Render
  ) {
    return { ...component, render: normalizeRender(component.render) };
  }

  if (typeof component !== "function" || component.cid || component.setup || component.render) {
    return component;
  }

  // Vue 2 async factories used (resolve) => resolve(component).
  if (component.length > 0) {
    return defineAsyncComponent(() => new Promise((resolve, reject) => {
      component((resolved) => resolve(resolved?.default || resolved), reject);
    }));
  }

  // Vue 2 also treated () => import(...) as an async component. Vue 3 calls
  // zero-arg functions as functional components, which renders the Promise.
  const source = Function.prototype.toString.call(component);
  if (/\bimport\s*\(/.test(source)) {
    return defineAsyncComponent(() => Promise.resolve(component()).then((resolved) => resolved?.default || resolved));
  }

  return component;
};

const normalizeRootOptions = (options = {}) => {
  const rootOptions = { ...options };
  delete rootOptions.el;
  delete rootOptions.router;
  delete rootOptions.store;

  // Vue 3 requires data to be a factory, including on the root instance.
  if (rootOptions.data && typeof rootOptions.data !== "function") {
    const initialData = rootOptions.data;
    rootOptions.data = () => ({ ...initialData });
  }

  if (rootOptions.render) {
    rootOptions.render = normalizeRender(rootOptions.render);
  }

  return rootOptions;
};

const applyPlugin = (app, plugin, options = []) => {
  if (plugin?.install || typeof plugin === "function") {
    app.use(plugin, ...options);
  }
};

export const applyPluginToLiveApps = (plugin, options = []) => {
  liveApps.forEach((app) => applyPlugin(app, plugin, options));
};

export const applyComponentToLiveApps = (name, component) => {
  const normalized = normalizeComponent(component);
  globalComponents[name] = normalized;
  liveApps.forEach((app) => app.component(name, normalized));
};

export const applyDirectiveToLiveApps = (name, directive) => {
  globalDirectives[name] = directive;
  liveApps.forEach((app) => app.directive(name, directive));
};

export const applyMixinToLiveApps = (mixin) => {
  globalMixins.push(mixin);
  liveApps.forEach((app) => app.mixin(mixin));
};

// Blade code keeps the value returned by `new Vue(...)` and later reads
// `$refs`, `$data`, methods, and data the way a Vue 2 instance exposed them.
const legacyInstanceHandler = {
  get(target, prop, receiver) {
    if (prop === "__legacyVueApp") return target;
    if (Reflect.has(target, prop)) {
      const value = Reflect.get(target, prop, receiver);
      return typeof value === "function" && prop !== "constructor"
        ? value.bind(target)
        : value;
    }

    const proxy = target.proxy;
    if (!proxy || !(prop in proxy)) return undefined;

    const value = proxy[prop];
    return typeof value === "function" ? value.bind(proxy) : value;
  },
  set(target, prop, value, receiver) {
    if (Reflect.has(target, prop) && prop !== "proxy") {
      return Reflect.set(target, prop, value, receiver);
    }
    if (target.proxy) {
      target.proxy[prop] = value;
      return true;
    }
    return Reflect.set(target, prop, value, receiver);
  },
  has(target, prop) {
    return Reflect.has(target, prop) || Boolean(target.proxy && prop in target.proxy);
  },
};

const registerRuntimeAssets = (app) => {
  const runtimeVue = window.Vue;
  if (!runtimeVue || runtimeVue === LegacyVueApp) return;

  Object.entries(runtimeVue.components || {}).forEach(([name, component]) => {
    app.component(name, normalizeComponent(component));
  });
  Object.entries(runtimeVue.directives || {}).forEach(([name, directive]) => {
    app.directive(name, directive);
  });
  (runtimeVue.plugins || []).forEach((plugin) => applyPlugin(app, plugin));
};

class LegacyVueApp {
  static component(name, component) {
    applyComponentToLiveApps(name, component);
  }

  static directive(name, directive) {
    applyDirectiveToLiveApps(name, directive);
  }

  static use(plugin, ...options) {
    globalPlugins.push([plugin, options]);
    applyPluginToLiveApps(plugin, options);
  }

  static mixin(mixin) {
    applyMixinToLiveApps(mixin);
  }

  static filter() {}

  static nextTick(callback) {
    return nextTick(callback);
  }

  static options = {
    components: globalComponents,
  };

  constructor(options = {}) {
    this.app = createApp(normalizeRootOptions(options));
    liveApps.add(this.app);

    const translate = window.ProcessMaker?.t || window.__ || ((key) => key);
    this.app.config.globalProperties.moment = window.moment || moment;
    this.app.config.globalProperties.$t = translate;
    this.app.config.globalProperties.$tc = translate;
    this.app.config.globalProperties.$te = (key) => Boolean(window.ProcessMaker?.i18n?.exists?.(key));

    installBootstrap(this.app);
    registerRuntimeAssets(this.app);

    Object.entries(globalComponents).forEach(([name, component]) => {
      this.app.component(name, normalizeComponent(component));
    });
    Object.entries(globalDirectives).forEach(([name, directive]) => {
      this.app.directive(name, directive);
    });
    globalMixins.forEach((mixin) => this.app.mixin(mixin));
    this.app.mixin(vue2CompatibilityMixin);
    globalPlugins.forEach(([plugin, pluginOptions]) => {
      applyPlugin(this.app, plugin, pluginOptions);
    });
    // Screen builder and form elements reinstall Bootstrap and can override
    // navbar collapse behavior. Reapply the host layer last.
    installBootstrap(this.app);

    // Vue 2 installed the router/store from the root options and auto-mounted
    // when `el` was provided. Vue 3 needs an explicit app.use() and mount.
    if (options.router) this.app.use(options.router);
    if (options.store) this.app.use(options.store);

    const wrapper = new Proxy(this, legacyInstanceHandler);
    if (options.el) this.$mount(options.el);
    return wrapper;
  }

  $mount(target) {
    if (this.proxy) return this.proxy;
    this.proxy = this.app.mount(target);
    return this.proxy;
  }

  $destroy() {
    liveApps.delete(this.app);
    this.app.unmount();
  }
}

/**
 * Transitional mount helper for entrypoints that still provide an Options API
 * root. It uses Vue 3 createApp internally and mounts the root immediately.
 */
export function mountPmApp(options = {}) {
  const instance = new LegacyVueApp(options);
  if (options.el) return instance.$mount(options.el);

  return {
    $mount(target) {
      return instance.$mount(target);
    },
  };
}

Object.assign(LegacyVueApp.prototype, {
  $createElement: h,
  $options: LegacyVueApp.options,
  moment,
});

export {
  createApp,
  defineComponent,
  h,
};

if (typeof window !== "undefined") {
  window.mountPmApp = mountPmApp;
}

export * from "vue/dist/vue.esm-bundler.js";

export default LegacyVueApp;

import { createApp } from "vue";
import { installBootstrap } from "../components/bootstrap";

/**
 * Create a ProcessMaker Vue 3 app with the globals expected by core SFCs.
 *
 * Individual pages can add their own plugins and components through the
 * returned app instance. This keeps the migration compatible with pages that
 * currently mount more than one Vue root.
 */
export default function createPmApp(rootComponent, {
  props,
  plugins = [],
  components = {},
  directives = {},
  globals = {},
  installUi = true,
} = {}) {
  const app = createApp(rootComponent, props);

  const translate = window.ProcessMaker?.t || ((key) => key);
  app.config.globalProperties.$t = translate;
  app.config.globalProperties.$tc = translate;
  app.config.globalProperties.$te = (key) => Boolean(window.ProcessMaker?.i18n?.exists?.(key));

  if (installUi) {
    installBootstrap(app);
  }

  Object.entries(components).forEach(([name, component]) => {
    app.component(name, component);
  });

  Object.entries(directives).forEach(([name, directive]) => {
    app.directive(name, directive);
  });

  Object.entries(globals).forEach(([name, value]) => {
    app.config.globalProperties[name] = value;
  });

  plugins.forEach((plugin) => {
    if (Array.isArray(plugin)) {
      app.use(...plugin);
      return;
    }

    app.use(plugin);
  });

  return app;
}

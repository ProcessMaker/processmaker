import { defineConfig, loadEnv } from "vite";
import laravel from "laravel-vite-plugin";
import vue from "@vitejs/plugin-vue";
import path from "path";
import { existsSync } from "fs";
import { pathToFileURL } from "url";
import yaml from "@rollup/plugin-yaml";
import { viteStaticCopy } from "vite-plugin-static-copy";

const stylesPath = path.resolve(__dirname, "resources/sass");
const nm = (...segments) => path.resolve(__dirname, "node_modules", ...segments);

// Monaco 0.58 publishes hashed AMD chunks next to editor.main.js.
// Copy the whole min/vs tree so the task Data editor can load locally.
// dest is relative to outDir (public/build), so '../vendor/...' resolves to public/vendor/...
const monacoSrc = "node_modules/monaco-editor/min/vs";
const monacoDest = "../vendor/monaco-editor/min/vs";
// vite-plugin-static-copy preserves src path segments unless stripBase is set.
const monacoStripBase = 4;
const monacoTargets = [
  {
    src: `${monacoSrc}/**/*`,
    dest: monacoDest,
    rename: { stripBase: monacoStripBase },
  },
];
const modelerImageTargets = existsSync(
  path.resolve(__dirname, "node_modules/@processmaker/modeler/dist/img"),
)
  ? [{
    src: "node_modules/@processmaker/modeler/dist/img/**/*",
    dest: "../js/img",
    rename: { stripBase: 5 },
  }]
  : [];

/**
 * @processmaker/modeler (Vue CLI lib) resolves SVG icons as:
 *   __webpack_require__.p + "img/start-event....svg"
 * Mix loads modeler-vendor from /js/, so setPublicPath sets p="/js/" and icons
 * hit public/js/img (copied in webpack.mix.js). Vite ESM has no script URL, so p
 * stays "" and relative img/... resolves against the page (/cases/img/...).
 * Rewrite to absolute /js/img/ paths Mix already publishes.
 */
const modelerPublicPathPlugin = {
  name: "processmaker-modeler-public-path",
  enforce: "pre",
  transform(code, id) {
    const normalized = id.replace(/\\/g, "/");
    if (!normalized.includes("/@processmaker/modeler/") || !normalized.includes("modeler.common")) {
      return null;
    }
    if (!code.includes("__webpack_require__.p + \"img/")) {
      return null;
    }
    return {
      code: code.replace(/__webpack_require__\.p \+ "img\//g, "\"/js/img/"),
      map: null,
    };
  },
};

/**
 * Resolve Webpack-style `~styles/...` imports used in Vue SFC <style lang="scss">.
 * Mirrors webpack.mix.js alias: styles -> resources/sass
 */
const stylesImporter = {
  findFileUrl(url) {
    if (url.startsWith("~styles/") || url.startsWith("styles/")) {
      const relative = url.replace(/^~?styles\//, "");
      return pathToFileURL(path.resolve(stylesPath, relative));
    }
    if (url === "~styles" || url === "styles") {
      return pathToFileURL(stylesPath);
    }
    return null;
  },
};

/**
 * vue-monaco's ESM build (dist/vue-monaco.es.js) has a CJS fallback:
 *   var monaco = require('monaco-editor');
 * that fires when `amdRequire` prop is falsy. In browser ESM context there is
 * no global `require`, so we stub it out here. The real loading is always done
 * via the `amdRequire` prop (set to `window.require` in vue-monaco-amd.js).
 */
// Package CSS bundles a full Bootstrap build after the component rules.
// Loading it after Mix app.css overrides breadcrumb, buttons, and layout.
const modelerCssWithoutBootstrap = {
  name: "pm:modeler-css-without-bootstrap",
  enforce: "pre",
  transform(code, id) {
    const normalized = id.replace(/\\/g, "/").split("?")[0];
    const isBundledPackageCss = (
      (normalized.endsWith("/modeler.css") && normalized.includes("/modeler/dist/"))
      || (normalized.endsWith("/vue-form-elements.css") && normalized.includes("/vue-form-elements/dist/"))
    );
    if (!isBundledPackageCss) {
      return null;
    }

    const bootstrapStart = code.indexOf("Licensed under MIT (https://github.com/twbs/bootstrap/");
    const bootstrapEnd = code.indexOf(".b-form-tags{", bootstrapStart);
    if (bootstrapStart < 0 || bootstrapEnd < 0) {
      return null;
    }

    const commentStart = code.lastIndexOf("/*", bootstrapStart);
    return {
      code: code.slice(0, commentStart) + code.slice(bootstrapEnd),
      map: null,
    };
  },
};

const vueMonacoRequireShim = {
  name: "pm:vue-monaco-require-shim",
  transform(code, id) {
    if (!id.includes("node_modules/vue-monaco")) return null;
    if (!code.includes("require('monaco-editor')")) return null;
    // Replace the CJS require with AMD window.require (synchronous single-arg form,
    // works if vs/editor/editor.main is already registered by loader.js).
    // This branch is only reached when amdRequire prop is falsy; with shared.monaco
    // loaded, window.require is always truthy so this is a safety net.
    return {
      code: code.replace(
        "require('monaco-editor')",
        "(window.require && window.require('monaco-editor'))",
      ),
      map: null,
    };
  },
};

/**
 * Tailwind's `content` globs make every SFC a PostCSS dependency of
 * tailwind.css, so Vite registers an extra `type: 'asset'` node under each
 * SFC's path. plugin-vue2 treats the first node without a `type=` query as the
 * SFC's main module and picks that asset node, sending the hot update to
 * tailwind.css instead of the component.
 */
/**
 * Mix/bootstrap set window._ globally; legacy code uses bare `_.method` without
 * importing lodash. Webpack ProvidePlugin injected lodash automatically — mirror
 * that here so Vite ESM bundles resolve `_` correctly.
 */
const lodashGlobalPlugin = {
  name: "pm:lodash-global",
  enforce: "pre",
  transform(code, id) {
    if (!/[/\\]resources[/\\]js[/\\]/.test(id)) {
      return null;
    }
    if (!/\b_\.[a-zA-Z_$]/.test(code)) {
      return null;
    }
    if (
      /from\s+['"]lodash/.test(code)
      || /require\s*\(\s*['"]lodash/.test(code)
      || /import\s+_\s+from/.test(code)
    ) {
      return null;
    }
    return {
      code: `import _ from "lodash";\n${code}`,
      map: null,
    };
  },
};

const vue2HmrMainModuleFix = {
  name: "pm:vue2-hmr-main-module-fix",
  enforce: "post",
  hotUpdate({ file, modules }) {
    if (!file.endsWith(".vue") || !modules.some((mod) => mod.type === "asset")) {
      return;
    }

    const candidates = this.environment.moduleGraph.getModulesByFile(file) ?? [];
    const mainModule = [...candidates].find(
      (mod) => mod.type !== "asset" && !/type=/.test(mod.url),
    );

    return mainModule ? [...modules, mainModule] : undefined;
  },
};

/**
 * Vite runs in parallel with Laravel Mix.
 * Mix continues to own public/css/* for legacy layouts; Vite compiles the same
 * SCSS/CSS sources for Vite pages via @vite([...]).
 */
export default defineConfig(({ mode }) => {
  const env = loadEnv(mode, process.cwd(), "");
  const appUrl = (env.APP_URL || "http://127.0.0.1:8092").replace(/\/$/, "");

  // Fonts live in Laravel public/. CSS from vite:dev is served from :5173, so
  // root-relative /css/... would hit Vite unless proxied. Absolute APP_URL fonts
  // break when the page origin differs (localhost vs LAN IP) — browser CORS.
  // Always use root-relative paths; proxy /css to Laravel during serve.
  const openSansPath = "/css/precompiled/npm-font-open-sans/fonts";
  const faPath = "/css/precompiled/fontawesome-free/webfonts";

  const fontAdditionalData = `
    $FontPathOpenSans: "${openSansPath}";
    $fa-font-path: "${faPath}";
  `;

  return {
    plugins: [
      lodashGlobalPlugin,
      modelerPublicPathPlugin,
      yaml(),
      laravel({
        // Keep Vite hot file away from public/hot so Laravel Mix's mix() helper
        // does not rewrite Mix assets (typeForm.js, etc.) to the Vite origin.
        hotFile: "storage/vite.hot",
        input: [
          "resources/js/loader/loaderMinimal.js",
          "resources/js/loader/loaderMonaco.js",

          "resources/js/vite/auth/login.js",
          "resources/js/app-login.js",
          "resources/js/app-layout.js",
          "resources/js/print-layout.js",
          "resources/js/app.js",
          "resources/js/translations/index.js",
          "resources/js/vite/tasks/loaderTasks.js",
          "resources/js/vite/tasks/tasks.js",

          "resources/js/tasks/loaderEdit.js",
          "resources/js/tasks/edit.js",
          "resources/js/tasks/loaderPreview.js",
          "resources/js/tasks/loaderOnlyPreview.js",
          "resources/js/tasks/preview.js",
          "resources/js/tasks/mobile.js",

          "resources/js/processes/screen-builder/loaderScreen.js",
          "resources/js/processes/screen-builder/typeForm.js",
          "resources/js/processes/screen-builder/typeDisplay.js",
          "resources/js/processes/screen-builder/main.js",

          "resources/js/notifications/index.js",

          "resources/js/templates/import/index.js",

          "resources/js/tasks/loaderTasks.js",
          "resources/js/tasks/show.js",
          "resources/js/inbox-rules/index.js",

          "resources/js/leave-warning.js",
          "resources/js/processes/processes.js",
          "resources/js/processes/edit.js",
          "resources/js/processes/newDesigner.js",
          "resources/js/processes/export/index.js",
          "resources/js/processes/import/index.js",
          "resources/js/templates/index.js",
          "resources/js/processes/categories/index.js",
          "resources/js/processes/archived.js",
          "resources/js/admin/users/index.js",
          "resources/js/admin/users/edit.js",
          "resources/js/admin/groups/index.js",
          "resources/js/admin/groups/edit.js",
          "resources/js/admin/auth-clients/index.js",
          "resources/js/admin/settings/index.js",
          "resources/js/admin/settings/ldaplogs.js",
          "resources/js/admin/cssOverride/edit.js",
          "resources/js/admin/script-executors/index.js",
          "resources/js/admin/tenant-queues/index.js",
          "resources/js/admin/devlink/index.js",
          "resources/js/admin/cases-retention/index.js",
          "resources/js/admin/logs/index.js",
          "resources/js/admin/auth/passwords/change.js",
          "resources/js/vite/auth/auth.js",

          "resources/js/admin/profile/edit.js",

          "resources/js/processes/environment-variables/index.js",
          "resources/js/processes/environment-variables/edit.js",
          "resources/js/processes/screens/loaderScreens.js",
          "resources/js/processes/screens/index.js",
          "resources/js/processes/screens/loaderScreenPreview.js",
          "resources/js/processes/screens/preview.js",
          "resources/js/processes/screen-templates/myTemplates.js",
          "resources/js/processes/screen-templates/publicTemplates.js",
          "resources/js/processes/screens/edit.js",
          "resources/js/processes/scripts/index.js",
          "resources/js/processes/scripts/editConfig.js",
          "resources/js/processes/scripts/edit.js",

          "resources/js/processes/scripts/preview.js",

          "resources/js/processes/modeler/globals.js",
          "resources/js/processes/modeler/loaderModeler.js",
          "resources/js/processes/modeler/index.js",
          "resources/js/processes/modeler/initialLoad.js",
          "resources/js/processes/modeler/loaderInflight.js",
          "resources/js/processes/modeler/process-map.js",
          "resources/js/process-map-layout.js",

          "resources/js/requests/loaderRequests.js",
          "resources/js/requests/loaderRequestsShow.js",
          "resources/js/requests/loaderRequestsPreview.js",
          "resources/js/requests/mobile.js",
          "resources/js/requests/index.js",
          "resources/js/requests/show.js",

          "resources/js/notifications/index.js",

          "resources/js/templates/import/index.js",
          "resources/js/templates/configure.js",
          "resources/js/templates/assets.js",

          "resources/js/processes/signals/index.js",
          "resources/js/processes/signals/edit.js",

          "resources/js/processes-catalogue/loaderProcessesCatalogue.js",
          "resources/js/processes-catalogue/processesCatalogue.js",
          "resources/jscomposition/cases/casesMain/loaderCasesMain.js",
          "resources/jscomposition/cases/casesMain/casesMain.js",
          "resources/jscomposition/cases/casesDetail/loaderCasesDetail.js",
          "resources/jscomposition/cases/casesDetail/casesDetail.js",
          "resources/js/initialLoad.js",
          // Same style entrypoints as webpack.mix.js
          "resources/sass/app.scss",
          "resources/sass/sidebar/sidebar.scss",
          "resources/sass/collapseDetails.scss",
          "resources/sass/tailwind.css",
        ],
        refresh: [
          "resources/views/**",
          "resources/sass/**",
        ],
      }),
      vue({
        template: {
          // Laravel owns absolute /img and /css URLs. Do not turn them into
          // Rollup imports when compiling the Vue 3 SFCs.
          transformAssetUrls: false,
        },
      }),
      vueMonacoRequireShim,
      modelerCssWithoutBootstrap,
      // dest paths are relative to outDir (public/build), so '../' escapes to public/
      viteStaticCopy({
        targets: [
          // Static images — stripBase removes the resources/img/ prefix so files land
          // directly under public/img/ (not public/img/resources/img/).
          {
            src: "resources/img/**/*",
            dest: "../img",
            rename: { stripBase: 2 },
          },
          // Vendor JS / Vue files served as plain scripts by Mix pages
          { src: "node_modules/snapsvg/dist/snap.svg.js", dest: "../js" },
          { src: "resources/js/components/CustomActions.vue", dest: "../js" },
          { src: "resources/js/components/DetailRow.vue", dest: "../js" },
          { src: "resources/js/components/FilterBar.vue", dest: "../js" },
          { src: "resources/js/timeout.js", dest: "../js" },
          // Modeler SVG icons (referenced by modeler's __webpack_require__.p → /js/img/)
          ...modelerImageTargets,
          // BPMN font symbols — layout expects /css/bpmn-symbols/css/bpmn.css
          {
            src: "node_modules/bpmn-font/dist/**/*",
            dest: "../css/bpmn-symbols",
            rename: { stripBase: 3 },
          },
          // Monaco Editor (mirrors webpack.mix.js lines 119-138)
          ...monacoTargets,
        ],
      }),
    ],
    resolve: {
      extensions: [".mjs", ".js", ".ts", ".jsx", ".tsx", ".json", ".vue"],
      dedupe: ["vue"],
      alias: {
        "vue/dist/vue.esm-bundler.js": nm("vue/dist/vue.esm-bundler.js"),
        vue: path.resolve(__dirname, "resources/js/vue.js"),
        "vue-router/dist/vue-router.mjs": nm("vue-router/dist/vue-router.mjs"),
        "vue-router/composables": path.resolve(
          __dirname,
          "resources/js/vue-router-composables.js",
        ),
        "vue-router": path.resolve(__dirname, "resources/js/vue-router.js"),
        // Bare peers imported by CI-linked screen-builder ESM
        // (/opt/packages/screen-builder/dist/vue-form-builder.es.js)
        "@processmaker/vue-form-elements": nm("@processmaker/vue-form-elements"),
        "@pm-modeler-bootstrap": path.resolve(
          __dirname,
          "../scripts/modeler/src/components/bootstrap/index.js",
        ),
        lodash: nm("lodash"),
        vuex: nm("vuex"),
        moment: nm("moment"),
        "moment-timezone": nm("moment-timezone"),
        "vue-monaco": path.resolve(__dirname, "resources/js/vue-monaco-amd.js"),
        "vue-uniq-ids": path.resolve(
          __dirname,
          "resources/js/compat/vue-uniq-ids.js",
        ),
        "vue-password": path.resolve(
          __dirname,
          "resources/js/compat/vue-password.js",
        ),
        "vue-cookies": path.resolve(
          __dirname,
          "resources/js/compat/vue-cookies.js",
        ),
        "vue-simple-uploader": path.resolve(
          __dirname,
          "resources/js/compat/vue-simple-uploader.js",
        ),
        "vue-color": path.resolve(__dirname, "resources/js/compat/vue-color.js"),
        "vue-chartjs": path.resolve(
          __dirname,
          "resources/js/compat/vue-chartjs.js",
        ),
        "vue-html2canvas": path.resolve(
          __dirname,
          "resources/js/compat/vue-html2canvas.js",
        ),
        styles: stylesPath,
        "~styles": stylesPath,
      },
    },
    css: {
      preprocessorOptions: {
        scss: {
          loadPaths: [stylesPath],
          importers: [stylesImporter],
          additionalData: fontAdditionalData,
        },
        sass: {
          loadPaths: [stylesPath],
          importers: [stylesImporter],
          additionalData: fontAdditionalData,
        },
      },
    },
    // Let Vite transform modeler.common.js (plugin above) instead of esbuild prebundle.
    optimizeDeps: {
      exclude: ["@processmaker/modeler"],
    },
    build: {
      outDir: "public/build",
      emptyOutDir: true,
      manifest: "manifest.json",
    },
    server: {
      host: "127.0.0.1",
      port: 5173,
      strictPort: true,
      origin: "http://127.0.0.1:5173",
      cors: {
        origin: true,
      },
      proxy: {
        "/css": {
          target: appUrl,
          changeOrigin: true,
        },
      },
      hmr: {
        host: "127.0.0.1",
        protocol: "ws",
      },
    },
  };
});

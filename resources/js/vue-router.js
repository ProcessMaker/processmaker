import {
  createRouter,
  createWebHashHistory,
  createWebHistory,
  RouterLink,
  RouterView,
  useRoute,
  useRouter,
} from "vue-router/dist/vue-router.mjs";

class RouterCompat {
  static install() {}

  constructor(options = {}) {
    const history = options.mode === "hash"
      ? createWebHashHistory(options.base)
      : createWebHistory(options.base);

    return createRouter({
      history,
      routes: options.routes || [],
    });
  }
}

export {
  createRouter,
  createWebHashHistory,
  createWebHistory,
  RouterLink,
  RouterView,
  useRoute,
  useRouter,
};

export default RouterCompat;

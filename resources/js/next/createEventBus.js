import mitt from "mitt";
import cookies from "./cookies";

/**
 * ProcessMaker's legacy event bus API is used by core components and
 * third-party packages. Keep that API while using a Vue 3-compatible bus.
 */
export default function createEventBus() {
  if (globalThis.__PROCESSMAKER_EVENT_BUS__) {
    return globalThis.__PROCESSMAKER_EVENT_BUS__;
  }

  const bus = mitt();
  const handlers = new WeakMap();
  // Temporary compatibility alias. New code should import cookies directly.
  bus.$cookies = cookies;

  bus.$on = (event, handler) => {
    const wrapped = (payload) => {
      if (Array.isArray(payload) && payload.__pmMultiArgs) {
        handler(...payload);
        return;
      }

      handler(payload);
    };

    handlers.set(handler, wrapped);
    bus.on(event, wrapped);
  };

  bus.$off = (event, handler) => {
    if (handler) {
      bus.off(event, handlers.get(handler) || handler);
      return;
    }

    bus.off(event);
  };

  bus.$emit = (event, ...args) => {
    if (args.length <= 1) {
      bus.emit(event, args[0]);
      return;
    }

    const payload = args.slice();
    Object.defineProperty(payload, "__pmMultiArgs", { value: true });
    bus.emit(event, payload);
  };

  bus.$once = (event, handler) => {
    const onceHandler = (...args) => {
      bus.$off(event, onceHandler);
      handler(...args);
    };

    bus.$on(event, onceHandler);
  };

  globalThis.__PROCESSMAKER_EVENT_BUS__ = bus;

  return bus;
}

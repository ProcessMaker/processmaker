const readCookies = () => document.cookie.split("; ").reduce((cookies, item) => {
  if (!item) return cookies;
  const [name, ...value] = item.split("=");
  cookies[name] = decodeURIComponent(value.join("="));
  return cookies;
}, {});

const cookies = {
  get(name) {
    return readCookies()[name];
  },
  set(name, value, expires) {
    document.cookie = `${name}=${encodeURIComponent(value)}${expires ? `; max-age=${expires}` : ""}; path=/`;
    return value;
  },
  remove(name) {
    document.cookie = `${name}=; max-age=0; path=/`;
  },
};

export default {
  install(app) {
    app.config.globalProperties.$cookies = cookies;
  },
};

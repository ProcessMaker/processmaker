const cookies = {
  get(name) {
    if (typeof document === "undefined") return undefined;

    const cookie = document.cookie
      .split("; ")
      .find((entry) => entry.startsWith(`${name}=`));

    return cookie ? decodeURIComponent(cookie.slice(name.length + 1)) : undefined;
  },

  set(name, value, options = {}) {
    if (typeof document === "undefined") return;

    const maxAge = options.expires ? `; max-age=${options.expires}` : "";
    document.cookie = `${name}=${encodeURIComponent(value)}; path=/${maxAge}`;
  },

  remove(name) {
    if (typeof document === "undefined") return;

    document.cookie = `${name}=; max-age=0; path=/`;
  },
};

export default cookies;

import html2canvas from "html2canvas";

export default {
  install(app) {
    app.config.globalProperties.$html2canvas = (element, options = {}) =>
      html2canvas(element, options);
  },
};

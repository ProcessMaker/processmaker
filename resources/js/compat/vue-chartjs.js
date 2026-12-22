import Chart from "chart.js";
import { defineComponent, h } from "vue";

const createChartComponent = (name, type) => defineComponent({
  name,
  props: {
    chartData: { type: Object, default: null },
    data: { type: Object, default: () => ({ labels: [], datasets: [] }) },
    options: { type: Object, default: () => ({}) },
    styles: { type: Object, default: () => ({}) },
  },
  mounted() {
    this.render();
  },
  beforeUnmount() {
    this.chart?.destroy();
  },
  methods: {
    render() {
      this.renderChart(this.chartData || this.data, this.options);
    },
    renderChart(data, options) {
      this.chart?.destroy();
      this.chart = new Chart(this.$refs.canvas, { type, data, options });
    },
  },
  watch: {
    data: { deep: true, handler: "render" },
    chartData: { deep: true, handler: "render" },
  },
  render() {
    return h("canvas", { ref: "canvas", style: this.styles });
  },
});

export const Line = createChartComponent("Line", "line");
export const Bar = createChartComponent("Bar", "bar");
export const HorizontalBar = createChartComponent("HorizontalBar", "horizontalBar");
export const Doughnut = createChartComponent("Doughnut", "doughnut");
export const Pie = createChartComponent("Pie", "pie");

export default { Line, Bar, HorizontalBar, Doughnut, Pie };

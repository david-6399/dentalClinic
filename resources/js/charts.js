import {
  ArcElement,
  BarController,
  BarElement,
  CategoryScale,
  Chart,
  DoughnutController,
  Filler,
  Legend,
  LineController,
  LineElement,
  LinearScale,
  PointElement,
  Tooltip,
} from 'chart.js';

Chart.register(
  LineController,
  BarController,
  DoughnutController,
  LineElement,
  BarElement,
  ArcElement,
  PointElement,
  CategoryScale,
  LinearScale,
  Tooltip,
  Legend,
  Filler,
);

const chartInstances = new WeakMap();

function registerChartWidget() {
  if (!window.Alpine || registerChartWidget.registered) return;
  registerChartWidget.registered = true;

  window.Alpine.data('chartWidget', () => ({
    init() {
      const canvas = this.$el.querySelector('canvas');
      if (!canvas) return;

      const instance = { chart: null, dataObserver: null, themeObserver: null };
      chartInstances.set(this.$el, instance);
      this.renderChart(canvas);
      instance.dataObserver = new MutationObserver(() => this.updateChart());
      instance.dataObserver.observe(this.$el, {
        attributes: true,
        attributeFilter: ['data-chart-labels', 'data-chart-datasets', 'data-chart-title'],
      });

      instance.themeObserver = new MutationObserver(() => this.updateChart());
      instance.themeObserver.observe(document.documentElement, {
        attributes: true,
        attributeFilter: ['class'],
      });
    },

    destroy() {
      const instance = chartInstances.get(this.$el);
      if (!instance) return;

      instance.dataObserver?.disconnect();
      instance.themeObserver?.disconnect();
      instance.chart?.destroy();
      chartInstances.delete(this.$el);
    },

    readData() {
      return {
        labels: JSON.parse(this.$el.dataset.chartLabels),
        datasets: JSON.parse(this.$el.dataset.chartDatasets),
      };
    },

    themeColors() {
      const styles = getComputedStyle(document.documentElement);
      const read = (name, fallback) => styles.getPropertyValue(name).trim() || fallback;

      return {
        primary: read('--color-primary-600', '#2563eb'),
        accent: read('--color-accent-600', '#14b8a6'),
        neutral: [
          read('--color-gray-200', '#e5e7eb'),
          read('--color-gray-500', '#6b7280'),
          read('--color-gray-700', '#374151'),
          read('--color-gray-300', '#d1d5db'),
        ],
      };
    },

    withTheme(datasets) {
      const colors = this.themeColors();
      const palette = [colors.primary, colors.accent, ...colors.neutral];
      const type = this.$el.dataset.chartType;

      return datasets.map((dataset, index) => {
        const color = palette[index % palette.length];

        if (type === 'doughnut') {
          return {
            ...dataset,
            backgroundColor: dataset.backgroundColor ?? dataset.data.map((_, itemIndex) => palette[itemIndex % palette.length]),
            borderColor: dataset.borderColor ?? (getComputedStyle(document.documentElement).getPropertyValue('--color-white').trim() || '#ffffff'),
          };
        }

        if (type === 'line') {
          return {
            ...dataset,
            borderColor: dataset.borderColor ?? color,
            backgroundColor: dataset.backgroundColor ?? this.toRgba(color, 0.16),
            pointBackgroundColor: dataset.pointBackgroundColor ?? color,
            fill: dataset.fill ?? true,
            tension: dataset.tension ?? 0.35,
          };
        }

        return {
          ...dataset,
          backgroundColor: dataset.backgroundColor ?? color,
          borderColor: dataset.borderColor ?? color,
          borderRadius: dataset.borderRadius ?? 4,
        };
      });
    },

    toRgba(color, alpha) {
      const match = color.match(/^#([0-9a-f]{6})$/i);
      if (!match) return color;

      const value = Number.parseInt(match[1], 16);
      return `rgba(${value >> 16}, ${(value >> 8) & 255}, ${value & 255}, ${alpha})`;
    },

    renderChart(canvas) {
      const data = this.readData();
      const colors = this.themeColors();
      const isDark = document.documentElement.classList.contains('dark');
      const textColor = isDark
        ? colors.neutral[0]
        : colors.neutral[2];
      const gridColor = isDark ? colors.neutral[2] : colors.neutral[0];

      const instance = chartInstances.get(this.$el);
      if (!instance) return;

      instance.chart = new Chart(canvas, {
        type: this.$el.dataset.chartType,
        data: {
          labels: data.labels,
          datasets: this.withTheme(data.datasets),
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          locale: 'fr-FR',
          plugins: {
            legend: {
              display: this.$el.dataset.chartType === 'doughnut' || data.datasets.length > 1,
              labels: { color: textColor },
            },
            tooltip: { titleColor: textColor, bodyColor: textColor },
          },
          scales: this.$el.dataset.chartType === 'doughnut' ? {} : {
            x: {
              grid: { display: false },
              ticks: { color: textColor },
            },
            y: {
              beginAtZero: true,
              grid: { color: gridColor },
              ticks: { color: textColor, precision: 0 },
            },
          },
        },
      });

      this.$dispatch('chart-ready', { id: this.$el.dataset.chartId });
    },

    updateChart() {
      const chart = chartInstances.get(this.$el)?.chart;
      if (!chart) return;

      const data = this.readData();
      const colors = this.themeColors();
      const isDark = document.documentElement.classList.contains('dark');
      const textColor = isDark
        ? colors.neutral[0]
        : colors.neutral[2];
      const gridColor = isDark ? colors.neutral[2] : colors.neutral[0];

      chart.data = {
        labels: data.labels,
        datasets: this.withTheme(data.datasets),
      };
      chart.options.plugins.legend.labels.color = textColor;
      chart.options.plugins.tooltip.titleColor = textColor;
      chart.options.plugins.tooltip.bodyColor = textColor;
      this.$el.querySelector('canvas')?.setAttribute(
        'aria-label',
        this.$el.dataset.chartTitle || 'Graphique',
      );

      if (chart.options.scales?.x) {
        chart.options.scales.x.ticks.color = textColor;
        chart.options.scales.y.ticks.color = textColor;
        chart.options.scales.y.grid.color = gridColor;
      }

      chart.update();
    },
  }));
}

document.addEventListener('alpine:init', registerChartWidget);
registerChartWidget();

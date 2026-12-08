<script setup>
import { computed } from 'vue';
import {
  Chart as ChartJS,
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  Title,
  Tooltip,
  Filler,
} from 'chart.js';
import { Line } from 'vue-chartjs';
import AppSkeleton from '@/components/ui/AppSkeleton.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import ErrorState from '@/components/ui/ErrorState.vue';
import { formatChartLabel, formatWibDateTime } from '@/composables/useFormat';
import { getHistoryChartColors, withAlpha } from '@/lib/chartColors';

ChartJS.register(CategoryScale, LinearScale, PointElement, LineElement, Title, Tooltip, Filler);

const METRICS = [
  { key: 'ph', label: 'pH Air', unit: 'pH', decimals: 2 },
  { key: 'water_temp_c', label: 'Suhu Air', unit: '°C', decimals: 1 },
  { key: 'water_level_cm', label: 'Tinggi Air', unit: 'cm', decimals: 1 },
  { key: 'air_temp_c', label: 'Suhu Udara', unit: '°C', decimals: 1 },
  { key: 'humidity_pct', label: 'Kelembapan', unit: '% RH', decimals: 0 },
];

const TIMEFRAMES = [
  { key: '1h', label: '1 Jam' },
  { key: '24h', label: '24 Jam' },
  { key: '7d', label: '7 Hari' },
];

const props = defineProps({
  readings: { type: Array, default: () => [] },
  metric: { type: String, default: 'ph' },
  range: { type: String, default: '24h' },
  thresholds: { type: Object, default: () => ({}) },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
});

const emit = defineEmits(['update:metric', 'update:range', 'retry']);

const idealBandPlugin = {
  id: 'pondIdealBand',
  beforeDatasetsDraw(chart, _args, pluginOptions) {
    if (!pluginOptions || pluginOptions.min == null || pluginOptions.max == null) return;
    const yScale = chart.scales?.y;
    const { chartArea, ctx } = chart;
    if (!yScale || !chartArea) return;

    const topY = yScale.getPixelForValue(pluginOptions.max);
    const bottomY = yScale.getPixelForValue(pluginOptions.min);
    const rectTop = Math.min(topY, bottomY);
    const rectHeight = Math.abs(bottomY - topY);

    ctx.save();
    ctx.beginPath();
    ctx.rect(
      chartArea.left,
      chartArea.top,
      chartArea.right - chartArea.left,
      chartArea.bottom - chartArea.top,
    );
    ctx.clip();

    const colors = getHistoryChartColors();
    const grad = ctx.createLinearGradient(0, rectTop, 0, rectTop + Math.max(rectHeight, 1));
    grad.addColorStop(0, colors.bandTop);
    grad.addColorStop(1, colors.bandBottom);
    ctx.fillStyle = grad;
    ctx.fillRect(chartArea.left, rectTop, chartArea.right - chartArea.left, rectHeight);

    ctx.strokeStyle = colors.bandBorder;
    ctx.setLineDash([4, 4]);
    ctx.lineWidth = 1;
    ctx.beginPath();
    ctx.moveTo(chartArea.left, topY);
    ctx.lineTo(chartArea.right, topY);
    ctx.moveTo(chartArea.left, bottomY);
    ctx.lineTo(chartArea.right, bottomY);
    ctx.stroke();

    if (pluginOptions.label) {
      ctx.fillStyle = colors.bandLabel;
      ctx.font = '600 10px "Plus Jakarta Sans", sans-serif';
      ctx.textAlign = 'right';
      const labelY = Math.max(chartArea.top + 13, Math.min(rectTop + 14, chartArea.bottom - 6));
      ctx.fillText(pluginOptions.label, chartArea.right - 8, labelY);
    }

    ctx.restore();
  },
};

const chartPlugins = [idealBandPlugin];

const activeMeta = computed(() => METRICS.find((m) => m.key === props.metric) || METRICS[0]);
const activeThreshold = computed(() => props.thresholds?.[props.metric] || null);

const hasData = computed(() =>
  (props.readings || []).some((r) => r[props.metric] !== null && r[props.metric] !== undefined),
);

const chartData = computed(() => {
  const rows = props.readings || [];
  const colors = getHistoryChartColors();
  const lineColor = colors.series[props.metric] || colors.phLine;
  const showPoints = rows.length <= 24;

  return {
    labels: rows.map((r) => formatChartLabel(r.recorded_at, props.range)),
    datasets: [
      {
        label: activeMeta.value.label,
        data: rows.map((r) =>
          r[props.metric] === null || r[props.metric] === undefined ? null : Number(r[props.metric]),
        ),
        borderColor: lineColor,
        backgroundColor: (ctx) => {
          const { chart } = ctx;
          const { ctx: c, chartArea } = chart;
          if (!chartArea) return withAlpha(lineColor, 0.12);
          const gradient = c.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
          gradient.addColorStop(0, withAlpha(lineColor, 0.22));
          gradient.addColorStop(1, withAlpha(lineColor, 0));
          return gradient;
        },
        fill: 'origin',
        borderWidth: 2.4,
        tension: 0.25,
        pointRadius: showPoints ? 2.5 : 0,
        pointHoverRadius: 5,
        pointBackgroundColor: colors.pointBg,
        pointBorderColor: lineColor,
        pointBorderWidth: 2,
        spanGaps: false,
      },
    ],
  };
});

const chartOptions = computed(() => {
  const colors = getHistoryChartColors();
  const meta = activeMeta.value;
  const band = activeThreshold.value;
  const hasBand =
    band &&
    band.ideal_min !== null &&
    band.ideal_min !== undefined &&
    band.ideal_max !== null &&
    band.ideal_max !== undefined;

  return {
    responsive: true,
    maintainAspectRatio: false,
    animation: { duration: 180 },
    interaction: { mode: 'index', intersect: false },
    plugins: {
      legend: { display: false },
      tooltip: {
        backgroundColor: colors.tooltipBg,
        titleColor: colors.tooltipTitle,
        bodyColor: colors.tooltipBody,
        padding: 10,
        cornerRadius: 8,
        callbacks: {
          title: (items) => {
            const idx = items?.[0]?.dataIndex;
            const row = idx !== undefined ? props.readings?.[idx] : null;
            return row?.recorded_at ? formatWibDateTime(row.recorded_at) : items?.[0]?.label || '';
          },
          label: (ctx) => {
            if (ctx.parsed.y === null || ctx.parsed.y === undefined) return null;
            return `${meta.label}: ${Number(ctx.parsed.y).toFixed(meta.decimals)} ${meta.unit}`;
          },
        },
      },
      pondIdealBand: hasBand
        ? {
            min: Number(band.ideal_min),
            max: Number(band.ideal_max),
            label: `IDEAL ${Number(band.ideal_min).toFixed(meta.decimals)}–${Number(band.ideal_max).toFixed(meta.decimals)} ${meta.unit}`,
          }
        : null,
    },
    scales: {
      x: {
        grid: { display: false },
        ticks: {
          color: colors.xTick,
          font: { size: 11, family: '"Plus Jakarta Sans", sans-serif' },
          maxTicksLimit: 7,
          maxRotation: 0,
        },
      },
      y: {
        type: 'linear',
        grid: { color: colors.yGrid },
        ticks: {
          color: colors.xTick,
          font: { size: 11, family: '"Plus Jakarta Sans", sans-serif' },
        },
      },
    },
  };
});
</script>

<template>
  <section class="bg-surface-container-lowest rounded-lg p-4 md:p-6 border border-secondary-fixed-dim/25 shadow-soft space-y-4">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
      <div>
        <h3 class="text-headline-sm font-bold text-on-surface">
          Grafik per Sensor · {{ activeMeta.label }}
        </h3>
        <p class="text-body-sm text-on-surface-variant">
          Tren pembacaan sensor terhadap rentang ideal spesies
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <div class="inline-flex flex-wrap items-center gap-1 p-1 bg-surface-container-low rounded-lg border border-outline-variant/25">
          <button
            v-for="m in METRICS"
            :key="m.key"
            type="button"
            class="min-h-[44px] md:min-h-[34px] px-2.5 py-1 rounded text-label-sm font-semibold transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
            :class="
              metric === m.key
                ? 'bg-surface-container-lowest text-primary shadow-soft'
                : 'text-on-surface-variant hover:text-on-surface'
            "
            @click="emit('update:metric', m.key)"
          >
            {{ m.label }}
          </button>
        </div>

        <div class="inline-flex items-center p-1 bg-surface-container-low rounded-full border border-outline-variant/25">
          <button
            v-for="tf in TIMEFRAMES"
            :key="tf.key"
            type="button"
            class="min-h-[44px] md:min-h-[34px] px-3 py-1 rounded-full text-label-sm font-semibold transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
            :class="
              range === tf.key
                ? 'bg-primary-container text-on-primary shadow-soft'
                : 'text-on-surface-variant hover:text-on-surface'
            "
            @click="emit('update:range', tf.key)"
          >
            {{ tf.label }}
          </button>
        </div>
      </div>
    </div>

    <div v-if="loading && !readings.length" class="py-6">
      <AppSkeleton :lines="5" height-class="h-8" />
    </div>

    <ErrorState
      v-else-if="error && !readings.length"
      title="Gagal memuat grafik sensor"
      :message="error"
      @retry="emit('retry')"
    />

    <EmptyState
      v-else-if="!hasData"
      icon="show_chart"
      title="Belum ada data sensor"
      :description="`Belum ada pembacaan ${activeMeta.label} pada rentang waktu yang dipilih.`"
    />

    <div v-else class="relative w-full h-56 sm:h-64">
      <Line :data="chartData" :options="chartOptions" :plugins="chartPlugins" />
    </div>
  </section>
</template>

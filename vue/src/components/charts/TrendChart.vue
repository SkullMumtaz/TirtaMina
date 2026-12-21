<script setup>
import { computed, ref } from 'vue';
import {
  Chart as ChartJS,
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  Title,
  Tooltip,
  Legend,
  Filler,
} from 'chart.js';
import { Line } from 'vue-chartjs';
import AppSkeleton from '@/components/ui/AppSkeleton.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import ErrorState from '@/components/ui/ErrorState.vue';
import { formatChartLabel, formatWibDateTime } from '@/composables/useFormat';
import { getTrendChartColors } from '@/lib/chartColors';

ChartJS.register(
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  Title,
  Tooltip,
  Legend,
  Filler,
);

const props = defineProps({
  readings: { type: Array, default: () => [] },
  range: {
    type: String,
    default: '24h',
    validator: (v) => ['1h', '24h', '7d'].includes(v),
  },
  interval: {
    type: String,
    default: '15m',
    validator: (v) => ['1m', '5m', '15m', '30m', '60m'].includes(v),
  },
  pondName: { type: String, default: '' },
  speciesName: { type: String, default: '' },
  thresholds: { type: Object, default: () => ({}) },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
});

const emit = defineEmits(['update:range', 'update:interval', 'retry']);

const bandMetric = ref('ph'); // 'ph' | 'water_temp_c'

const TIMEFRAMES = [
  { key: '1h', label: '1 Jam' },
  { key: '24h', label: '24 Jam' },
  { key: '7d', label: '7 Hari' },
];

const INTERVALS = [
  { key: '1m', label: '1 menit – Pemantauan intensif' },
  { key: '5m', label: '5 menit – Pemantauan cepat' },
  { key: '15m', label: '15 menit – Default (Standar)' },
  { key: '30m', label: '30 menit – Hemat daya' },
  { key: '60m', label: '60 menit – Sangat hemat daya' },
];

const idealBandPlugin = {
  id: 'idealBand',
  beforeDatasetsDraw(chart, _args, pluginOptions) {
    if (!pluginOptions || pluginOptions.min == null || pluginOptions.max == null) return;
    const yAxisId = pluginOptions.axisId || 'y';
    const yScale = chart.scales?.[yAxisId];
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

    const colors = getTrendChartColors();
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

const hasChartData = computed(() =>
  (props.readings || []).some(
    (r) =>
      (r.ph !== null && r.ph !== undefined) ||
      (r.water_temp_c !== null && r.water_temp_c !== undefined),
  ),
);

const activeThreshold = computed(() => props.thresholds?.[bandMetric.value] || null);
const phThreshold = computed(() => props.thresholds?.ph || null);
const tempThreshold = computed(() => props.thresholds?.water_temp_c || null);

const periodSummary = computed(() => {
  const rows = props.readings || [];
  const phVals = rows.map((r) => r.ph).filter((v) => v !== null && v !== undefined).map(Number);
  const tempVals = rows
    .map((r) => r.water_temp_c)
    .filter((v) => v !== null && v !== undefined)
    .map(Number);

  const avgPh = phVals.length
    ? (phVals.reduce((sum, v) => sum + v, 0) / phVals.length).toFixed(2)
    : '—';
  const avgTemp = tempVals.length
    ? (tempVals.reduce((sum, v) => sum + v, 0) / tempVals.length).toFixed(1)
    : '—';

  return { avgPh, avgTemp };
});

const rangeLabel = computed(
  () => TIMEFRAMES.find((t) => t.key === props.range)?.label || '24 Jam',
);
const intervalLabel = computed(
  () => INTERVALS.find((item) => item.key === props.interval)?.label || INTERVALS[2].label,
);

const chartData = computed(() => {
  const rows = props.readings || [];
  const showPoints = rows.length <= 20;
  const colors = getTrendChartColors();

  return {
    labels: rows.map((r) => formatChartLabel(r.recorded_at, props.range)),
    datasets: [
      {
        label: 'pH Air',
        yAxisID: 'y',
        data: rows.map((r) => (r.ph === null || r.ph === undefined ? null : Number(r.ph))),
        borderColor: colors.phLine,
        backgroundColor: (ctx) => {
          const { chart } = ctx;
          const { ctx: c, chartArea } = chart;
          if (!chartArea) return colors.phFillFallback;
          const gradient = c.createLinearGradient(0, chartArea.top, 0, chartArea.bottom);
          gradient.addColorStop(0, colors.phFillTop);
          gradient.addColorStop(1, colors.phFillBottom);
          return gradient;
        },
        fill: 'origin',
        borderWidth: 2.5,
        tension: 0.3,
        pointRadius: showPoints ? 2.5 : 0,
        pointHoverRadius: 5,
        pointBackgroundColor: colors.pointBg,
        pointBorderColor: colors.phLine,
        pointBorderWidth: 2,
        spanGaps: false,
      },
      {
        label: 'Suhu Air (°C)',
        yAxisID: 'y1',
        data: rows.map((r) =>
          r.water_temp_c === null || r.water_temp_c === undefined ? null : Number(r.water_temp_c),
        ),
        borderColor: colors.tempLine,
        backgroundColor: 'transparent',
        borderDash: [6, 3],
        borderWidth: 2.2,
        tension: 0.3,
        fill: false,
        pointRadius: showPoints ? 2.5 : 0,
        pointHoverRadius: 5,
        pointBackgroundColor: colors.pointBg,
        pointBorderColor: colors.tempLine,
        pointBorderWidth: 2,
        spanGaps: false,
      },
    ],
  };
});

const chartOptions = computed(() => {
  const colors = getTrendChartColors();
  const phIdealMin = phThreshold.value?.ideal_min;
  const phIdealMax = phThreshold.value?.ideal_max;
  const tempIdealMin = tempThreshold.value?.ideal_min;
  const tempIdealMax = tempThreshold.value?.ideal_max;

  const band = activeThreshold.value;
  const hasBand =
    band &&
    band.ideal_min !== null &&
    band.ideal_min !== undefined &&
    band.ideal_max !== null &&
    band.ideal_max !== undefined;

  const bandTitle =
    bandMetric.value === 'ph'
      ? `ZONA IDEAL pH (${Number(band?.ideal_min).toFixed(1)}–${Number(band?.ideal_max).toFixed(1)})`
      : `ZONA IDEAL SUHU (${Number(band?.ideal_min).toFixed(1)}–${Number(band?.ideal_max).toFixed(1)}°C)`;

  return {
    responsive: true,
    maintainAspectRatio: false,
    animation: { duration: 200 },
    interaction: {
      mode: 'index',
      intersect: false,
    },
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
            return ctx.dataset.yAxisID === 'y1'
              ? `Suhu Air: ${ctx.parsed.y.toFixed(1)} °C`
              : `pH Air: ${ctx.parsed.y.toFixed(2)}`;
          },
        },
      },
      idealBand: hasBand
        ? {
            axisId: bandMetric.value === 'ph' ? 'y' : 'y1',
            min: Number(band.ideal_min),
            max: Number(band.ideal_max),
            label: bandTitle,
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
        position: 'left',
        suggestedMin: phIdealMin != null ? Number(phIdealMin) - 0.5 : 5.5,
        suggestedMax: phIdealMax != null ? Number(phIdealMax) + 0.5 : 9.0,
        grid: {
          color: colors.yGrid,
        },
        ticks: {
          color: colors.yTick,
          font: { size: 11, family: '"Plus Jakarta Sans", sans-serif' },
        },
      },
      y1: {
        type: 'linear',
        position: 'right',
        suggestedMin: tempIdealMin != null ? Number(tempIdealMin) - 1.5 : 22,
        suggestedMax: tempIdealMax != null ? Number(tempIdealMax) + 1.5 : 33,
        grid: { drawOnChartArea: false },
        ticks: {
          color: colors.y1Tick,
          font: { size: 11, family: '"Plus Jakarta Sans", sans-serif' },
          callback: (value) => `${value}°`,
        },
      },
    },
  };
});
</script>

<template>
  <section
    class="bg-surface-container-lowest rounded-lg p-4 md:p-6 border border-secondary-fixed-dim/25 shadow-soft"
  >
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4 md:mb-6">
      <div>
        <h3 class="text-headline-sm font-bold text-on-surface">
          Fluktuasi pH dan Suhu Air{{ pondName ? ` · ${pondName}` : '' }}
        </h3>
        <p class="text-body-sm text-on-surface-variant">
          Korelasi kestabilan keasaman &amp; suhu air{{
            speciesName ? ` (Ambang ${speciesName})` : ''
          }}
        </p>
      </div>

      <div
        class="inline-flex items-center bg-surface-container-low p-1 rounded-full border border-outline-variant/30 self-start sm:self-auto"
        role="group"
        aria-label="Rentang waktu grafik"
      >
        <button
          v-for="tf in TIMEFRAMES"
          :key="tf.key"
          type="button"
          class="min-h-[44px] md:min-h-[36px] px-3.5 py-1 rounded-full text-label-sm font-semibold transition-all focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
          :class="
            range === tf.key
              ? 'bg-surface-container-lowest text-primary shadow-soft'
              : 'text-on-surface-variant hover:text-on-surface'
          "
          @click="emit('update:range', tf.key)"
        >
          {{ tf.label }}
        </button>
      </div>
    </div>

    <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-3 mb-4">
      <label class="block text-label-sm font-semibold text-on-surface">
        Interval rata-rata
        <select
          :value="interval"
          class="block mt-1 min-h-[44px] w-full sm:w-auto rounded-lg border-outline-variant bg-surface-container-lowest text-on-surface text-body-sm focus:border-primary focus:ring-primary"
          @change="emit('update:interval', $event.target.value)"
        >
          <option v-for="option in INTERVALS" :key="option.key" :value="option.key">
            {{ option.label }}
          </option>
        </select>
      </label>
    </div>

    <div v-if="loading && !readings.length" class="py-6">
      <AppSkeleton :lines="5" height-class="h-8" />
    </div>

    <ErrorState
      v-else-if="error && !readings.length"
      title="Gagal memuat grafik tren"
      :message="error"
      @retry="emit('retry')"
    />

    <EmptyState
      v-else-if="!hasChartData"
      icon="show_chart"
      title="Belum ada data tren"
      :description="`Belum ada pembacaan pH atau suhu air dalam ${rangeLabel.toLowerCase()} terakhir.`"
    />

    <div v-else class="relative w-full h-52 sm:h-64">
      <Line :data="chartData" :options="chartOptions" :plugins="chartPlugins" />
    </div>

    <div
      class="flex flex-col md:flex-row md:items-center justify-between gap-3 pt-4 mt-4 border-t border-outline-variant/30 text-label-sm"
    >
      <div class="flex flex-wrap items-center gap-x-5 gap-y-2">
        <div class="flex items-center gap-2">
          <span class="w-3.5 h-1 bg-primary rounded-full" />
          <span class="text-on-surface font-semibold">pH Air (Kiri)</span>
        </div>

        <div class="flex items-center gap-2">
          <span class="w-3.5 h-0.5 border-t-2 border-dashed border-secondary" />
          <span class="text-on-surface font-semibold">Suhu Air °C (Kanan)</span>
        </div>

        <div
          v-if="
            (phThreshold?.ideal_min != null && phThreshold?.ideal_max != null) ||
            (tempThreshold?.ideal_min != null && tempThreshold?.ideal_max != null)
          "
          class="flex items-center gap-1.5"
        >
          <span class="w-3.5 h-3.5 rounded-sm bg-secondary-fixed border border-secondary/30" />
          <span class="text-on-surface-variant">Pita Ideal:</span>
          <button
            v-if="phThreshold?.ideal_min != null && phThreshold?.ideal_max != null"
            type="button"
            class="px-2 py-0.5 rounded-full text-[11px] font-semibold transition-colors"
            :class="
              bandMetric === 'ph'
                ? 'bg-secondary-container text-on-surface'
                : 'bg-surface-container-low text-on-surface-variant hover:text-on-surface'
            "
            @click="bandMetric = 'ph'"
          >
            pH ({{ Number(phThreshold.ideal_min).toFixed(1) }}–{{
              Number(phThreshold.ideal_max).toFixed(1)
            }})
          </button>
          <button
            v-if="tempThreshold?.ideal_min != null && tempThreshold?.ideal_max != null"
            type="button"
            class="px-2 py-0.5 rounded-full text-[11px] font-semibold transition-colors"
            :class="
              bandMetric === 'water_temp_c'
                ? 'bg-secondary-container text-on-surface'
                : 'bg-surface-container-low text-on-surface-variant hover:text-on-surface'
            "
            @click="bandMetric = 'water_temp_c'"
          >
            Suhu ({{ Number(tempThreshold.ideal_min).toFixed(1) }}–{{
              Number(tempThreshold.ideal_max).toFixed(1)
            }}°C)
          </button>
        </div>
      </div>

      <div class="text-on-surface-variant tnum">
        Rata-rata {{ rangeLabel }} · {{ intervalLabel }}:
        <span class="font-semibold text-on-surface">pH {{ periodSummary.avgPh }}</span>
        •
        <span class="font-semibold text-on-surface">Suhu {{ periodSummary.avgTemp }}°C</span>
      </div>
    </div>
  </section>
</template>

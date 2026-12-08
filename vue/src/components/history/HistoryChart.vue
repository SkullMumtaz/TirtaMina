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
  Legend,
} from 'chart.js';
import { Line } from 'vue-chartjs';
import AppSkeleton from '@/components/ui/AppSkeleton.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import ErrorState from '@/components/ui/ErrorState.vue';
import { formatChartLabel, formatWibDateTime } from '@/composables/useFormat';
import { getHistoryChartColors } from '@/lib/chartColors';

ChartJS.register(
  CategoryScale,
  LinearScale,
  PointElement,
  LineElement,
  Title,
  Tooltip,
  Legend,
);

const METRIC_META = {
  ph: { label: 'pH Air', unit: 'pH', decimals: 2, axis: 'yPh', dashed: false },
  water_temp_c: { label: 'Suhu Air', unit: '°C', decimals: 1, axis: 'yTemp', dashed: false },
  air_temp_c: { label: 'Suhu Udara', unit: '°C', decimals: 1, axis: 'yTemp', dashed: true },
  humidity_pct: { label: 'Kelembapan', unit: '% RH', decimals: 0, axis: 'yHum', dashed: false },
  water_level_cm: { label: 'Tinggi Air', unit: 'cm', decimals: 1, axis: 'yLevel', dashed: false },
};

const props = defineProps({
  readings: { type: Array, default: () => [] },
  selectedMetrics: { type: Array, default: () => ['ph', 'water_temp_c'] },
  interval: { type: String, default: 'raw' },
  pondName: { type: String, default: '' },
  rangeLabel: { type: String, default: '' },
  truncated: { type: Boolean, default: false },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
});

const emit = defineEmits(['retry']);

const activeMetrics = computed(() =>
  props.selectedMetrics.filter((m) => Boolean(METRIC_META[m])),
);

const hasChartData = computed(() =>
  (props.readings || []).some((row) =>
    activeMetrics.value.some((m) => row[m] !== null && row[m] !== undefined),
  ),
);

const labelRangeMode = computed(() => (props.interval === 'day' || props.interval === 'hour' ? '7d' : '24h'));

const chartData = computed(() => {
  const rows = props.readings || [];
  const colors = getHistoryChartColors();
  const showPoints = rows.length <= 24;

  return {
    labels: rows.map((r) => formatChartLabel(r.recorded_at, labelRangeMode.value)),
    datasets: activeMetrics.value.map((metric) => {
      const meta = METRIC_META[metric];
      const lineColor = colors.series[metric] || colors.phLine;
      return {
        label: meta.unit ? `${meta.label} (${meta.unit})` : meta.label,
        yAxisID: meta.axis,
        metricKey: metric,
        data: rows.map((r) => (r[metric] === null || r[metric] === undefined ? null : Number(r[metric]))),
        borderColor: lineColor,
        backgroundColor: lineColor,
        borderDash: meta.dashed ? [6, 3] : undefined,
        borderWidth: 2.2,
        tension: 0.25,
        fill: false,
        pointRadius: showPoints ? 2.5 : 0,
        pointHoverRadius: 5,
        pointBackgroundColor: colors.pointBg,
        pointBorderColor: lineColor,
        pointBorderWidth: 2,
        spanGaps: false,
      };
    }),
  };
});

const chartOptions = computed(() => {
  const colors = getHistoryChartColors();
  const usedAxes = [];
  for (const m of activeMetrics.value) {
    const axis = METRIC_META[m].axis;
    if (!usedAxes.includes(axis)) {
      usedAxes.push(axis);
    }
  }

  const primaryAxis = usedAxes[0] || null;
  const secondaryAxis = usedAxes[1] || null;

  function buildAxis(id, opts = {}) {
    const isPrimary = primaryAxis === id;
    const isSecondary = secondaryAxis === id;
    const display = isPrimary || isSecondary;
    return {
      type: 'linear',
      display,
      position: isSecondary && !isPrimary ? 'right' : 'left',
      grid: {
        display: isPrimary,
        drawOnChartArea: isPrimary,
        color: colors.yGrid,
      },
      ticks: {
        color: colors.xTick,
        font: { size: 11, family: '"Plus Jakarta Sans", sans-serif' },
        callback: opts.tickCallback,
      },
      ...opts.extra,
    };
  }

  return {
    responsive: true,
    maintainAspectRatio: false,
    animation: { duration: 180 },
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
            const key = ctx.dataset.metricKey;
            const meta = METRIC_META[key];
            if (!meta) return `${ctx.dataset.label}: ${ctx.parsed.y}`;
            const suffix = meta.unit ? ` ${meta.unit}` : '';
            return `${meta.label}: ${Number(ctx.parsed.y).toFixed(meta.decimals)}${suffix}`;
          },
        },
      },
    },
    scales: {
      x: {
        grid: { display: false },
        ticks: {
          color: colors.xTick,
          font: { size: 11, family: '"Plus Jakarta Sans", sans-serif' },
          maxTicksLimit: 8,
          maxRotation: 0,
        },
      },
      ...(usedAxes.includes('yPh')
        ? {
            yPh: buildAxis('yPh', {
              extra: { suggestedMin: 5.5, suggestedMax: 9.0 },
            }),
          }
        : {}),
      ...(usedAxes.includes('yTemp')
        ? {
            yTemp: buildAxis('yTemp', {
              tickCallback: (v) => `${v}°`,
              extra: { suggestedMin: 22, suggestedMax: 34 },
            }),
          }
        : {}),
      ...(usedAxes.includes('yHum')
        ? {
            yHum: buildAxis('yHum', {
              tickCallback: (v) => `${v}%`,
              extra: { suggestedMin: 30, suggestedMax: 100 },
            }),
          }
        : {}),
      ...(usedAxes.includes('yLevel')
        ? {
            yLevel: buildAxis('yLevel', {
              tickCallback: (v) => `${v} cm`,
              extra: { suggestedMin: 20, suggestedMax: 120 },
            }),
          }
        : {}),
    },
  };
});

const legendItems = computed(() => {
  const colors = getHistoryChartColors();
  return activeMetrics.value.map((m) => ({
    key: m,
    label: METRIC_META[m].label,
    unit: METRIC_META[m].unit,
    color: colors.series[m] || colors.phLine,
    dashed: METRIC_META[m].dashed,
  }));
});
</script>

<template>
  <section class="bg-surface-container-lowest rounded-lg p-4 md:p-6 border border-secondary-fixed-dim/25 shadow-soft space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
      <div>
        <h3 class="text-headline-sm font-bold text-on-surface">
          Grafik Historis Sensor{{ pondName ? ` · ${pondName}` : '' }}
        </h3>
        <p class="text-body-sm text-on-surface-variant">
          {{ rangeLabel || 'Rentang waktu terpilih' }} · Resolusi:
          <span class="font-semibold text-on-surface">
            {{ interval === 'day' ? 'Harian' : interval === 'hour' ? 'Per Jam' : 'Mentah (Raw)' }}
          </span>
        </p>
      </div>

      <span
        v-if="readings.length"
        class="self-start sm:self-center px-3 py-1 rounded-full bg-surface-container-low text-label-sm font-semibold text-primary tnum"
      >
        {{ readings.length }} titik grafik
      </span>
    </div>

    <div
      v-if="truncated"
      class="px-3 py-2 rounded-md bg-warning/15 border border-warning/35 text-label-sm text-warning-text"
    >
      Menampilkan maksimal 500 titik terakhir pada grafik. Perkecil rentang tanggal atau pilih interval Per Jam / Harian untuk melihat ringkasan rentang lebih panjang.
    </div>

    <div v-if="loading && !readings.length" class="py-6">
      <AppSkeleton :lines="5" height-class="h-8" />
    </div>

    <ErrorState
      v-else-if="error && !readings.length"
      title="Gagal memuat grafik riwayat"
      :message="error"
      @retry="emit('retry')"
    />

    <EmptyState
      v-else-if="!hasChartData"
      icon="show_chart"
      title="Belum ada data grafik"
      description="Tidak ada data pembacaan sensor pada rentang tanggal dan filter sensor yang dipilih."
    />

    <div v-else class="relative w-full h-60 sm:h-72">
      <Line :data="chartData" :options="chartOptions" />
    </div>

    <div
      v-if="legendItems.length"
      class="pt-3 border-t border-outline-variant/25 flex flex-wrap items-center gap-x-5 gap-y-2 text-label-sm"
    >
      <div v-for="item in legendItems" :key="item.key" class="flex items-center gap-2">
        <span
          class="w-4 h-0.5 rounded-full"
          :class="item.dashed ? 'border-t-2 border-dashed' : 'h-1'"
          :style="item.dashed ? { borderColor: item.color } : { backgroundColor: item.color }"
        />
        <span class="font-semibold text-on-surface">
          {{ item.label }} <span class="text-on-surface-variant font-normal">({{ item.unit }})</span>
        </span>
      </div>
    </div>
  </section>
</template>

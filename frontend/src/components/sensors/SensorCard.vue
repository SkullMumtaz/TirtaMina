<script setup>
import { computed } from 'vue';
import StatusChip from '@/components/ui/StatusChip.vue';
import { formatMetricValue } from '@/composables/useFormat';

const props = defineProps({
  title: { type: String, required: true },
  sensorHint: { type: String, default: '' },
  value: { type: [Number, String], default: null },
  decimals: { type: Number, default: 1 },
  unit: { type: String, default: '' },
  status: { type: String, default: 'unknown' },
  statusLabel: { type: String, default: '' },
  idealText: { type: String, default: '' },
  secondaryLabel: { type: String, default: '' },
  secondaryValue: { type: String, default: '' },
  sparklineValues: { type: Array, default: () => [] },
  offline: { type: Boolean, default: false },
});

const STROKE_CLASSES = {
  normal: 'text-primary-container',
  info: 'text-secondary',
  warning: 'text-warning',
  danger: 'text-danger',
  unknown: 'text-outline',
};

const formattedValue = computed(() => formatMetricValue(props.value, props.decimals));
const hasValue = computed(() => formattedValue.value !== '—');
const strokeClass = computed(() => STROKE_CLASSES[props.status] || STROKE_CLASSES.unknown);

const sparkline = computed(() => {
  const numeric = (props.sparklineValues || [])
    .map((v) => (v === null || v === undefined ? NaN : Number(v)))
    .filter((v) => Number.isFinite(v));

  if (numeric.length < 2) {
    return { hasData: false, path: '', lastX: 0, lastY: 14 };
  }

  const slice = numeric.slice(-24);
  const min = Math.min(...slice);
  const max = Math.max(...slice);
  const span = max - min;
  const width = 100;
  const padY = 4;
  const height = 28 - padY * 2;

  const coords = slice.map((val, idx) => {
    const x = (idx / (slice.length - 1)) * width;
    const y = span === 0 ? 14 : padY + height - ((val - min) / span) * height;
    return { x: Number(x.toFixed(2)), y: Number(y.toFixed(2)) };
  });

  let d = `M ${coords[0].x},${coords[0].y}`;
  for (let i = 1; i < coords.length; i += 1) {
    const prev = coords[i - 1];
    const curr = coords[i];
    const midX = Number(((prev.x + curr.x) / 2).toFixed(2));
    const midY = Number(((prev.y + curr.y) / 2).toFixed(2));
    d += ` Q ${prev.x},${prev.y} ${midX},${midY}`;
  }
  const last = coords[coords.length - 1];
  d += ` L ${last.x},${last.y}`;

  return {
    hasData: true,
    path: d,
    lastX: last.x,
    lastY: last.y,
  };
});
</script>

<template>
  <article
    class="bg-surface-container-lowest rounded-lg p-3.5 md:p-5 border border-secondary-fixed-dim/25 shadow-soft hover:shadow-elevated transition-all flex flex-col justify-between"
    :class="offline ? 'opacity-90' : ''"
  >
    <div>
      <div class="flex flex-wrap items-center justify-between gap-1.5 mb-2">
        <div class="min-w-0">
          <h4 class="text-label-md text-secondary font-semibold truncate">
            {{ title }}
          </h4>
          <p v-if="sensorHint" class="text-label-sm text-on-surface-variant">
            {{ sensorHint }}
          </p>
        </div>

        <StatusChip :status="status" :label="statusLabel" />
      </div>

      <div class="flex items-baseline gap-1.5 my-1.5">
        <span
          class="text-2xl sm:text-metric-stat font-bold tracking-tight tnum"
          :class="hasValue ? 'text-on-surface' : 'text-outline'"
        >
          {{ formattedValue }}
        </span>
        <span v-if="unit" class="text-body-sm text-on-surface-variant font-medium">
          {{ unit }}
        </span>
      </div>

      <div
        v-if="secondaryLabel"
        class="mt-1.5 flex items-center justify-between gap-2 rounded bg-surface-container-low/80 px-2.5 py-1 text-label-sm"
      >
        <span class="text-on-surface-variant">{{ secondaryLabel }}</span>
        <span class="font-bold text-on-surface tnum">{{ secondaryValue }}</span>
      </div>

      <p v-if="idealText" class="mt-1.5 text-label-sm text-on-surface-variant leading-snug">
        {{ idealText }}
      </p>
    </div>

    <div class="pt-3 mt-3 border-t border-outline-variant/20">
      <div v-if="sparkline.hasData" class="w-full h-8">
        <svg
          class="w-full h-full overflow-visible"
          :class="strokeClass"
          viewBox="0 0 100 28"
          preserveAspectRatio="none"
          aria-hidden="true"
        >
          <path
            :d="sparkline.path"
            fill="none"
            stroke="currentColor"
            stroke-linecap="round"
            stroke-linejoin="round"
            stroke-width="2.2"
            vector-effect="non-scaling-stroke"
          />
        </svg>
      </div>
      <div
        v-else
        class="w-full h-8 flex items-center justify-between gap-2 text-label-sm text-outline"
      >
        <span class="flex-1 border-b border-dashed border-outline-variant/60" />
        <span class="shrink-0 text-[11px]">Belum ada tren</span>
      </div>
    </div>
  </article>
</template>

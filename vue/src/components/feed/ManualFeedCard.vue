<script setup>
import { computed, ref, watch } from 'vue';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import StatusChip from '@/components/ui/StatusChip.vue';

const props = defineProps({
  pond: { type: Object, required: true },
  feederState: { type: Object, default: null },
  fedTodayCount: { type: Number, default: 0 },
  lastOkFeedAt: { type: String, default: null },
  commandPending: { type: Boolean, default: false },
  hasDevice: { type: Boolean, default: false },
});

const emit = defineEmits(['feed']);

const maxDuration = computed(() => Math.max(1, Number(props.pond.feed_max_duration_s) || 15));
const isCalibrated = computed(
  () => props.pond.grams_per_second !== null && Number(props.pond.grams_per_second) > 0,
);

const duration = ref(Math.min(3, maxDuration.value));
const confirmOpen = ref(false);
const inputError = ref('');

watch(
  () => [props.pond.id, props.pond.feed_max_duration_s],
  () => {
    duration.value = Math.min(Math.max(1, duration.value || 3), maxDuration.value);
    inputError.value = '';
  },
);

const presetDurations = computed(() => {
  const candidates = [2, 3, 5, 10];
  const filtered = candidates.filter((d) => d <= maxDuration.value);
  if (!filtered.length) return [maxDuration.value];
  if (maxDuration.value > 10 && !filtered.includes(maxDuration.value)) {
    return [...filtered.slice(0, 3), maxDuration.value];
  }
  return filtered;
});

const estimatedGrams = computed(() => {
  if (!isCalibrated.value) return null;
  const val = Number(duration.value) * Number(props.pond.grams_per_second);
  if (!Number.isFinite(val) || val <= 0) return null;
  return val >= 100 ? Math.round(val) : Number(val.toFixed(1));
});

const remainingGapMinutes = computed(() => {
  if (!props.lastOkFeedAt || !props.pond.feed_min_gap_min) return 0;
  const lastMs = new Date(props.lastOkFeedAt).getTime();
  if (Number.isNaN(lastMs)) return 0;
  const elapsedMin = (Date.now() - lastMs) / 60000;
  const remain = Math.ceil(Number(props.pond.feed_min_gap_min) - elapsedMin);
  return remain > 0 ? remain : 0;
});

const isDailyLimitReached = computed(
  () => props.fedTodayCount >= (Number(props.pond.feed_max_per_day) || 1),
);

function formatPresetGrams(sec) {
  if (!isCalibrated.value) return null;
  const g = sec * Number(props.pond.grams_per_second);
  return g >= 100 ? Math.round(g) : Number(g.toFixed(1));
}

function selectPreset(sec) {
  duration.value = sec;
  inputError.value = '';
}

function openConfirm() {
  const val = Math.round(Number(duration.value));
  if (!Number.isInteger(val) || val < 1) {
    inputError.value = 'Durasi minimal 1 detik.';
    return;
  }
  if (val > maxDuration.value) {
    inputError.value = `Durasi maksimal adalah ${maxDuration.value} detik.`;
    return;
  }
  duration.value = val;
  inputError.value = '';
  confirmOpen.value = true;
}

function confirmFeed() {
  confirmOpen.value = false;
  emit('feed', duration.value);
}
</script>

<template>
  <AppCard class="space-y-4">
    <div class="flex items-start justify-between gap-3">
      <div class="flex items-center gap-3 min-w-0">
        <div class="w-11 h-11 rounded-md bg-primary-container text-on-primary flex items-center justify-center shrink-0">
          <AppIcon name="restaurant" :size="22" />
        </div>
        <div class="min-w-0">
          <h3 class="text-label-lg font-bold text-on-surface">Pakan Manual</h3>
          <p class="text-label-sm text-on-surface-variant">Buka gerbang servo berdasarkan durasi (detik)</p>
        </div>
      </div>

      <StatusChip
        :status="feederState?.is_on ? 'normal' : 'info'"
        :label="feederState?.is_on ? 'Gerbang Terbuka' : 'Siaga'"
      />
    </div>

    <!-- Limits Strip -->
    <div class="grid grid-cols-3 gap-2 p-3 rounded-md bg-surface-container-low border border-outline-variant/25 text-center">
      <div>
        <span class="block text-label-sm text-on-surface-variant">Harian</span>
        <span
          class="text-label-lg font-bold tnum"
          :class="isDailyLimitReached ? 'text-danger' : 'text-on-surface'"
        >
          {{ fedTodayCount }}/{{ pond.feed_max_per_day }}x
        </span>
      </div>
      <div class="border-x border-outline-variant/30 px-1">
        <span class="block text-label-sm text-on-surface-variant">Jeda Min</span>
        <span class="text-label-lg font-bold text-on-surface tnum">
          {{ pond.feed_min_gap_min }} mnt
        </span>
      </div>
      <div>
        <span class="block text-label-sm text-on-surface-variant">Maks Durasi</span>
        <span class="text-label-lg font-bold text-on-surface tnum">
          {{ maxDuration }} dtk
        </span>
      </div>
    </div>

    <!-- Limit / Gap Notice -->
    <div
      v-if="isDailyLimitReached || remainingGapMinutes > 0"
      class="p-2.5 rounded-md bg-warning/15 border border-warning/35 flex items-start gap-2 text-label-sm text-warning-text"
    >
      <AppIcon name="warning" :size="16" class="shrink-0 mt-0.5" />
      <span>
        <template v-if="isDailyLimitReached">
          Batas harian ({{ pond.feed_max_per_day }}x/hari) telah tercapai. Server akan menolak pemberian pakan baru hari ini.
        </template>
        <template v-else>
          Jeda minimum antar pakan masih tersisa ±{{ remainingGapMinutes }} menit lagi.
        </template>
      </span>
    </div>

    <!-- Preset Chips -->
    <div class="space-y-2">
      <div class="flex items-center justify-between text-label-sm">
        <label :for="`manual-feed-dur-${pond.id}`" class="font-semibold text-on-surface">
          Durasi Bukaan Pintu (detik)
        </label>
        <span class="font-bold text-primary tnum">{{ duration }} detik</span>
      </div>

      <div class="grid grid-cols-4 gap-2">
        <button
          v-for="sec in presetDurations"
          :key="sec"
          type="button"
          :disabled="commandPending"
          class="min-h-[48px] py-2 px-2 rounded-md border flex flex-col items-center justify-center transition-all disabled:opacity-50"
          :class="
            duration === sec
              ? 'border-2 border-primary-container bg-secondary-fixed text-primary font-bold'
              : 'border-outline-variant/40 bg-surface-container-low text-on-surface hover:border-primary-container'
          "
          @click="selectPreset(sec)"
        >
          <span class="text-label-lg font-bold tnum">{{ sec }} dtk</span>
          <span v-if="isCalibrated" class="text-[11px] text-secondary tnum">
            ±{{ formatPresetGrams(sec) }} g
          </span>
        </button>
      </div>

      <div class="flex items-center gap-3 pt-1">
        <input
          v-model.number="duration"
          type="range"
          min="1"
          :max="maxDuration"
          step="1"
          :disabled="commandPending"
          aria-label="Slider durasi pakan"
          class="flex-1 min-w-0 h-2 bg-surface-container-highest rounded-lg appearance-none cursor-pointer accent-primary disabled:opacity-50"
        />
        <input
          :id="`manual-feed-dur-${pond.id}`"
          v-model.number="duration"
          type="number"
          min="1"
          :max="maxDuration"
          step="1"
          :disabled="commandPending"
          class="w-20 h-10 px-2.5 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm font-semibold text-on-surface text-center tnum focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50 disabled:opacity-50"
        />
      </div>

      <p v-if="inputError" class="text-label-sm text-danger font-medium">{{ inputError }}</p>

      <p v-if="isCalibrated && estimatedGrams !== null" class="text-label-sm text-secondary font-semibold tnum">
        Estimasi: ± {{ estimatedGrams }} g (setelah kalibrasi)
      </p>
      <p v-else class="text-label-sm text-on-surface-variant">
        Belum dikalibrasi — hanya menampilkan durasi bukaan (detik).
      </p>
    </div>

    <AppButton
      variant="primary"
      size="lg"
      block
      :disabled="commandPending || !hasDevice"
      @click="openConfirm"
    >
      <AppIcon name="door_open" :size="20" />
      <span>Buka Pintu Pakan Sekarang ({{ duration }} dtk)</span>
    </AppButton>

    <AppDialog
      :open="confirmOpen"
      title="Konfirmasi Pakan Manual"
      @close="confirmOpen = false"
    >
      <div class="space-y-3 text-body-sm text-on-surface">
        <p>
          Anda akan membuka gerbang pakan untuk <strong>{{ pond.name }}</strong> dengan durasi:
        </p>

        <div class="p-3.5 rounded-md bg-surface-container-low border border-outline-variant/25 space-y-1.5">
          <div class="flex items-center justify-between">
            <span class="text-on-surface-variant">Durasi Bukaan</span>
            <span class="font-bold text-primary text-body-md tnum">{{ duration }} detik</span>
          </div>
          <div v-if="isCalibrated && estimatedGrams !== null" class="flex items-center justify-between">
            <span class="text-on-surface-variant">Perkiraan Takaran</span>
            <span class="font-semibold text-secondary tnum">± {{ estimatedGrams }} g (setelah kalibrasi)</span>
          </div>
          <div v-else class="text-label-sm text-on-surface-variant pt-1">
            Dispenser belum dikalibrasi; takaran dalam gram tidak ditampilkan.
          </div>
        </div>

        <p class="text-label-sm text-on-surface-variant">
          Batas kolam: maks {{ pond.feed_max_per_day }}x/hari dan jeda minimum {{ pond.feed_min_gap_min }} menit.
        </p>
      </div>

      <template #footer>
        <AppButton variant="secondary" @click="confirmOpen = false">Batal</AppButton>
        <AppButton variant="primary" @click="confirmFeed">
          <AppIcon name="send" :size="16" />
          <span>Ya, Buka Pintu Pakan</span>
        </AppButton>
      </template>
    </AppDialog>
  </AppCard>
</template>

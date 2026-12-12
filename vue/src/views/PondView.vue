<script setup>
import { computed, onUnmounted, ref, watch } from 'vue';
import { RouterLink, useRouter } from 'vue-router';
import { pondsApi } from '@/api/ponds';
import { useAuthStore } from '@/stores/auth';
import { usePondStore } from '@/stores/pond';
import { usePolling } from '@/composables/usePolling';
import { formatMetricValue, formatRelativeTime, formatWibDateTime } from '@/composables/useFormat';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import AppSkeleton from '@/components/ui/AppSkeleton.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import ErrorState from '@/components/ui/ErrorState.vue';
import StatusChip from '@/components/ui/StatusChip.vue';
import AddPondModal from '@/components/pond/AddPondModal.vue';
import DeletePondModal from '@/components/pond/DeletePondModal.vue';
import HarvestSection from '@/components/pond/HarvestSection.vue';
import PondSensorChart from '@/components/pond/PondSensorChart.vue';


const ALL_METRICS = 'ph,water_temp_c,air_temp_c,humidity_pct,water_level_cm';

const EVALUATED_METRICS = [
  { key: 'ph', label: 'pH Air', hint: 'Sensor pH', unit: 'pH', decimals: 2 },
  { key: 'water_temp_c', label: 'Suhu Air', hint: 'DS18B20', unit: '°C', decimals: 1 },
  { key: 'water_level_cm', label: 'Tinggi Air', hint: 'JSN-SR04T', unit: 'cm', decimals: 1 },
];

const router = useRouter();
const auth = useAuthStore();
const pondStore = usePondStore();

const selectedMetric = ref('ph');
const chartRange = ref('24h');
const chartReadings = ref([]);
const latestError = ref('');
const readingsLoading = ref(false);
const readingsError = ref('');
const addPondOpen = ref(false);
const deletePondOpen = ref(false);

let readingsAbort = null;
let readingsSeq = 0;

const activePondId = computed(() => pondStore.selectedPond?.id || null);
const latest = computed(() =>
  pondStore.latest?.pond?.id === activePondId.value ? pondStore.latest : null,
);
const activePond = computed(() => latest.value?.pond || pondStore.selectedPond || null);
const reading = computed(() => latest.value?.reading || null);
const statuses = computed(() => latest.value?.statuses || {});
const thresholds = computed(() =>
  latest.value?.thresholds && !Array.isArray(latest.value.thresholds)
    ? latest.value.thresholds
    : {},
);
const actuators = computed(() =>
  latest.value?.actuators && !Array.isArray(latest.value.actuators)
    ? latest.value.actuators
    : {},
);
const device = computed(() => latest.value?.device ?? activePond.value?.device ?? null);

const isInitialLoading = computed(
  () =>
    (pondStore.loadingPonds && !pondStore.ponds.length) ||
    (Boolean(activePondId.value) && !latest.value && !latestError.value),
);

function getRangeParams(range) {
  const to = new Date();
  const hoursMap = { '1h': 1, '24h': 24, '7d': 24 * 7 };
  const from = new Date(to.getTime() - (hoursMap[range] || 24) * 3600 * 1000);
  return {
    from: from.toISOString(),
    to: to.toISOString(),
    interval: range === '1h' ? 'raw' : 'hour',
  };
}

async function fetchSensorReadings(pondId = activePondId.value, range = chartRange.value, externalSignal = null) {
  if (!pondId) return;
  if (readingsAbort) readingsAbort.abort();
  readingsAbort = new AbortController();
  const signal = externalSignal || readingsAbort.signal;
  const seq = ++readingsSeq;

  if (!chartReadings.value.length) readingsLoading.value = true;
  readingsError.value = '';

  try {
    const { from, to, interval } = getRangeParams(range);
    let res = await pondsApi.getReadings(
      pondId,
      { from, to, interval, metrics: ALL_METRICS, limit: range === '1h' ? 180 : 250 },
      { signal },
    );
    if (seq !== readingsSeq || activePondId.value !== pondId) return;

    let rows = res.data || [];
    if (range === '24h' && rows.length === 0) {
      res = await pondsApi.getReadings(
        pondId,
        { from, to, interval: 'raw', metrics: ALL_METRICS, limit: 500 },
        { signal },
      );
      if (seq !== readingsSeq || activePondId.value !== pondId) return;
      rows = res.data || [];
    }

    chartReadings.value = rows;
  } catch (err) {
    if (err?.name === 'AbortError' || seq !== readingsSeq) return;
    readingsError.value = err?.message || 'Gagal memuat riwayat sensor.';
  } finally {
    if (seq === readingsSeq) {
      readingsLoading.value = false;
    }
  }
}

async function pollPond(signal) {
  const pondId = activePondId.value;
  if (!pondId) return;

  const latestPromise = pondStore
    .fetchLatest(pondId, { signal })
    .then(() => {
      if (activePondId.value === pondId) latestError.value = '';
    })
    .catch((err) => {
      if (err?.name !== 'AbortError' && activePondId.value === pondId) {
        latestError.value = err?.message || 'Gagal memuat data terbaru kolam.';
      }
      throw err;
    });

  await Promise.allSettled([latestPromise, fetchSensorReadings(pondId, chartRange.value, signal)]);
  await latestPromise;
}

const polling = usePolling(pollPond, { intervalMs: 10000, maxBackoffMs: 60000 });

watch(
  activePondId,
  (newId, oldId) => {
    if (!newId) {
      polling.stop();
      chartReadings.value = [];
      latestError.value = '';
      readingsError.value = '';
      return;
    }
    if (newId !== oldId) {
      latestError.value = '';
      readingsError.value = '';
      chartReadings.value = [];
      polling.start(true);
    }
  },
  { immediate: true },
);

watch(chartRange, (newRange) => {
  if (!activePondId.value) return;
  chartReadings.value = [];
  fetchSensorReadings(activePondId.value, newRange);
});

function thresholdRangeBar(metricKey) {
  const t = thresholds.value?.[metricKey];
  const val = reading.value?.[metricKey];
  if (!t || t.crit_min == null || t.crit_max == null || t.ideal_min == null || t.ideal_max == null) {
    return null;
  }
  const cMin = Number(t.crit_min);
  const cMax = Number(t.crit_max);
  const iMin = Number(t.ideal_min);
  const iMax = Number(t.ideal_max);
  const span = cMax - cMin;
  if (span <= 0) return null;

  const clampPct = (v) => Math.max(0, Math.min(100, ((v - cMin) / span) * 100));
  const idealLeft = clampPct(iMin);
  const idealRight = clampPct(iMax);
  const markerLeft = val !== null && val !== undefined ? clampPct(Number(val)) : null;

  return {
    idealLeft: `${idealLeft}%`,
    idealWidth: `${Math.max(0, idealRight - idealLeft)}%`,
    markerLeft: markerLeft !== null ? `${markerLeft}%` : null,
  };
}

function handlePondCreated(payload) {
  if (payload?.isFirstPond) {
    router.push('/');
  }
}

onUnmounted(() => {
  if (readingsAbort) readingsAbort.abort();
});
</script>

<template>
  <div class="space-y-5 md:space-y-6">
    <!-- Top pond load error -->
    <ErrorState
      v-if="pondStore.error && !pondStore.ponds.length && !pondStore.loadingPonds"
      title="Gagal memuat daftar kolam"
      :message="pondStore.error"
      @retry="pondStore.fetchPonds"
    />

    <!-- Empty pond state -->
    <EmptyState
      v-else-if="!pondStore.loadingPonds && !pondStore.ponds.length"
      icon="water"
      title="Belum ada kolam"
      description="Tambahkan kolam pertama Anda untuk mulai memantau kualitas air dan perangkat budidaya."
    >
      <template #action>
        <AppButton variant="primary" @click="addPondOpen = true">
          <AppIcon name="add" :size="18" />
          <span>Tambah Kolam</span>
        </AppButton>
      </template>
    </EmptyState>

    <!-- Initial loading skeleton -->
    <template v-else-if="isInitialLoading">
      <div class="space-y-4">
        <AppCard><AppSkeleton :lines="4" height-class="h-7" /></AppCard>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
          <AppCard v-for="n in 3" :key="n"><AppSkeleton :lines="3" height-class="h-6" /></AppCard>
        </div>
      </div>
    </template>

    <!-- Initial error -->
    <ErrorState
      v-else-if="latestError && !latest"
      title="Gagal memuat detail kolam"
      :message="latestError"
      @retry="polling.refresh"
    />

    <template v-else-if="activePond">
      <!-- Pond Switcher Grid -->
      <section v-if="pondStore.ponds.length > 1" class="space-y-2.5">
        <div class="flex items-center justify-between">
          <h2 class="text-label-lg font-bold text-on-surface">Daftar Kolam Terhubung</h2>
          <span class="text-label-sm text-on-surface-variant tnum">{{ pondStore.ponds.length }} Kolam</span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
          <button
            v-for="pond in pondStore.ponds"
            :key="pond.id"
            type="button"
            class="text-left p-4 rounded-lg border transition-all bg-surface-container-lowest shadow-soft hover:shadow-elevated"
            :class="
              pond.id === activePond.id
                ? 'border-2 border-primary-container ring-1 ring-primary-container/20'
                : 'border-secondary-fixed-dim/25'
            "
            @click="pondStore.selectPond(pond.id)"
          >
            <div class="flex items-start justify-between gap-2">
              <div class="min-w-0">
                <p class="text-label-lg font-bold text-on-surface truncate">{{ pond.name }}</p>
                <p class="text-label-sm text-on-surface-variant truncate">
                  {{ pond.species?.name || 'Spesies belum diatur' }}
                </p>
              </div>
              <span
                v-if="pond.id === activePond.id"
                class="px-2 py-0.5 rounded-full bg-primary-container text-on-primary text-[11px] font-semibold shrink-0"
              >
                Aktif
              </span>
            </div>

            <div class="mt-3 pt-2.5 border-t border-outline-variant/20 flex items-center justify-between gap-2 text-label-sm">
              <span class="text-on-surface-variant truncate">
                {{ pond.device?.name || 'Belum ada perangkat' }}
              </span>
              <StatusChip
                v-if="pond.device"
                :status="pond.device.is_online ? 'online' : 'offline'"
              />
            </div>
          </button>
        </div>
      </section>

      <!-- Active Pond & Species Profile -->
      <AppCard class="space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-4 border-b border-outline-variant/25">
          <div>
            <div class="flex flex-wrap items-center gap-2.5">
              <h2 class="text-headline-md font-bold text-on-surface">{{ activePond.name }}</h2>
              <span
                v-if="activePond.species"
                class="inline-flex items-center gap-1.5 px-3 py-1 rounded-full bg-surface-container text-primary text-label-md font-semibold"
              >
                <AppIcon name="phishing" :size="16" />
                <span>{{ activePond.species.name }}</span>
              </span>
              <StatusChip
                v-if="device"
                :status="device.is_online ? 'online' : 'offline'"
              />
            </div>
            <p class="text-body-sm text-on-surface-variant mt-1 tnum">
              <template v-if="device">
                Perangkat: <strong class="text-on-surface">{{ device.name }}</strong> ({{ device.uid }})
                <template v-if="device.last_seen_at">
                  · Terlihat {{ formatRelativeTime(device.last_seen_at) }}
                </template>
              </template>
              <template v-else>Kolam belum ditautkan ke perangkat ESP32.</template>
              <template v-if="reading?.recorded_at">
                · Update sensor: {{ formatWibDateTime(reading.recorded_at) }}
              </template>
            </p>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <AppButton variant="secondary" size="sm" @click="addPondOpen = true">
              <AppIcon name="add" :size="16" />
              <span>Tambah Kolam</span>
            </AppButton>
            <RouterLink
              to="/kontrol"
              class="inline-flex items-center gap-1.5 min-h-[44px] md:min-h-[40px] px-3.5 py-2 rounded border border-secondary-fixed-dim text-on-surface hover:bg-secondary-container/25 text-label-md font-semibold transition-colors"
            >
              <AppIcon name="tune" :size="16" />
              <span>Kontrol Aktuator</span>
            </RouterLink>
            <RouterLink
              to="/pengaturan"
              class="inline-flex items-center gap-1.5 min-h-[44px] md:min-h-[40px] px-3.5 py-2 rounded bg-primary-container text-on-primary hover:bg-primary text-label-md font-semibold transition-colors"
            >
              <AppIcon name="settings" :size="16" />
              <span>Pengaturan Kolam</span>
            </RouterLink>
            <AppButton
              v-if="activePond"
              variant="danger-outline"
              size="sm"
              class="min-h-[44px] md:min-h-[40px] px-3.5 py-2"
              @click="deletePondOpen = true"
            >
              <AppIcon name="delete" :size="16" />
              <span>Hapus Kolam</span>
            </AppButton>
          </div>
        </div>

        <!-- Unverified species banner -->
        <div
          v-if="activePond.species && activePond.species.is_verified === false"
          role="status"
          class="rounded-md bg-warning/15 border border-warning/40 px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2"
        >
          <div class="flex items-start gap-2.5 text-body-sm">
            <AppIcon name="warning" :size="20" class="text-warning-text shrink-0 mt-0.5" />
            <div>
              <p class="font-bold text-warning-text">
                Nilai ambang batas spesies "{{ activePond.species.name }}" belum diverifikasi
              </p>
              <p class="text-label-sm text-on-surface mt-0.5">
                {{ activePond.species.source_note || 'Nilai bawaan masih berupa placeholder. Verifikasi dengan referensi resmi sebelum operasional.' }}
              </p>
            </div>
          </div>
          <RouterLink
            v-if="auth.isAdmin"
            to="/pengaturan"
            class="text-label-md font-semibold text-primary hover:underline shrink-0"
          >
            Verifikasi di Pengaturan →
          </RouterLink>
        </div>

        <!-- Pond Configuration Snapshot -->
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-label-sm">
          <div class="p-3 rounded-md bg-surface-container-low border border-outline-variant/25">
            <span class="text-on-surface-variant block">Otomasi Heater</span>
            <span class="text-body-sm font-bold text-on-surface tnum mt-0.5 block">
              <template v-if="activePond.heater_on_below_c != null && activePond.heater_off_above_c != null">
                Nyala &lt; {{ activePond.heater_on_below_c }}°C · Mati &gt; {{ activePond.heater_off_above_c }}°C
              </template>
              <template v-else>Belum diatur</template>
            </span>
          </div>

          <div class="p-3 rounded-md bg-surface-container-low border border-outline-variant/25">
            <span class="text-on-surface-variant block">Mode Filter Air</span>
            <span class="text-body-sm font-bold text-on-surface tnum mt-0.5 block">
              <template v-if="activePond.filter_mode === 'cycle'">
                Siklus {{ activePond.filter_on_min }} mnt / {{ activePond.filter_every_h }} jam
              </template>
              <template v-else>Manual</template>
            </span>
          </div>

          <div class="p-3 rounded-md bg-surface-container-low border border-outline-variant/25">
            <span class="text-on-surface-variant block">Batas Pakan &amp; Kalibrasi</span>
            <span class="text-body-sm font-bold text-on-surface tnum mt-0.5 block">
              Maks {{ activePond.feed_max_per_day }}x/hari · Jeda {{ activePond.feed_min_gap_min }} mnt
              <template v-if="activePond.grams_per_second">
                · {{ activePond.grams_per_second }} g/dtk
              </template>
            </span>
          </div>
        </div>
      </AppCard>

      <!-- Species Thresholds & Live Metrics -->
      <section class="space-y-3">
        <div class="flex items-center justify-between">
          <h3 class="text-headline-sm font-bold text-on-surface">
            Ambang Batas Spesies &amp; Pembacaan Terkini
          </h3>
          <span class="text-label-sm text-on-surface-variant">
            {{ activePond.species?.name || '—' }}
          </span>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 xl:grid-cols-4 gap-4">
          <AppCard
            v-for="m in EVALUATED_METRICS"
            :key="m.key"
            class="flex flex-col justify-between space-y-3"
          >
            <div>
              <div class="flex items-center justify-between gap-2">
                <div>
                  <h4 class="text-label-lg font-bold text-on-surface">{{ m.label }}</h4>
                  <p class="text-label-sm text-on-surface-variant">{{ m.hint }}</p>
                </div>
                <StatusChip :status="statuses[m.key] || 'unknown'" />
              </div>

              <div class="mt-3 flex items-baseline gap-1.5">
                <span class="text-metric-stat font-bold text-on-surface tnum">
                  {{ formatMetricValue(reading?.[m.key], m.decimals) }}
                </span>
                <span class="text-body-sm text-on-surface-variant">{{ m.unit }}</span>
              </div>
            </div>

            <div class="space-y-2 pt-2 border-t border-outline-variant/20 text-label-sm">
              <div v-if="thresholdRangeBar(m.key)" class="space-y-1">
                <div class="w-full h-2 rounded-full bg-surface-container relative overflow-hidden">
                  <div
                    class="absolute inset-y-0 bg-nominal/45 rounded-full"
                    :style="{
                      left: thresholdRangeBar(m.key).idealLeft,
                      width: thresholdRangeBar(m.key).idealWidth,
                    }"
                  />
                  <div
                    v-if="thresholdRangeBar(m.key).markerLeft"
                    class="absolute top-0 bottom-0 w-1.5 -ml-[3px] bg-primary rounded-full"
                    :style="{ left: thresholdRangeBar(m.key).markerLeft }"
                  />
                </div>
              </div>

              <div v-if="thresholds[m.key]" class="space-y-0.5 text-on-surface-variant tnum">
                <div class="flex justify-between">
                  <span>Ideal:</span>
                  <strong class="text-on-surface">
                    {{ thresholds[m.key].ideal_min ?? '—' }} – {{ thresholds[m.key].ideal_max ?? '—' }} {{ m.unit }}
                  </strong>
                </div>
                <div class="flex justify-between">
                  <span>Kritis:</span>
                  <span>
                    &lt; {{ thresholds[m.key].crit_min ?? '—' }} atau &gt; {{ thresholds[m.key].crit_max ?? '—' }} {{ m.unit }}
                  </span>
                </div>
              </div>
              <p v-else class="text-on-surface-variant">Ambang belum diatur.</p>
            </div>
          </AppCard>

          <!-- DHT22 Environment Card -->
          <AppCard class="flex flex-col justify-between space-y-3">
            <div>
              <div class="flex items-center justify-between gap-2">
                <div>
                  <h4 class="text-label-lg font-bold text-on-surface">Lingkungan Udara</h4>
                  <p class="text-label-sm text-on-surface-variant">DHT22</p>
                </div>
                <StatusChip status="info" label="Informasi" />
              </div>

              <div class="mt-3 space-y-1">
                <div class="flex items-baseline justify-between">
                  <span class="text-label-sm text-on-surface-variant">Kelembapan</span>
                  <span class="text-headline-md font-bold text-on-surface tnum">
                    {{ formatMetricValue(reading?.humidity_pct, 0) }} <span class="text-label-sm font-normal">% RH</span>
                  </span>
                </div>
                <div class="flex items-baseline justify-between">
                  <span class="text-label-sm text-on-surface-variant">Suhu Udara</span>
                  <span class="text-headline-md font-bold text-on-surface tnum">
                    {{ formatMetricValue(reading?.air_temp_c, 1) }} <span class="text-label-sm font-normal">°C</span>
                  </span>
                </div>
              </div>
            </div>

            <p class="pt-2 border-t border-outline-variant/20 text-label-sm text-on-surface-variant">
              Parameter lingkungan pendukung; tidak memiliki ambang bahaya otomatis.
            </p>
          </AppCard>
        </div>
      </section>

      <!-- Per-Sensor Trend Chart -->
      <PondSensorChart
        v-model:metric="selectedMetric"
        v-model:range="chartRange"
        :readings="chartReadings"
        :thresholds="thresholds"
        :loading="readingsLoading"
        :error="readingsError"
        @retry="fetchSensorReadings(activePond.id, chartRange)"
      />

      <!-- Actuator Status Summary -->
      <AppCard class="space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <div>
            <h3 class="text-headline-sm font-bold text-on-surface">Status Aktuator Kolam</h3>
            <p class="text-body-sm text-on-surface-variant">
              Status terkini heater, filter air, dan servo feeder pakan
            </p>
          </div>
          <div class="flex items-center gap-2">
            <AppButton variant="secondary" size="sm" @click="$router.push('/kontrol')">
              <span>Buka Kontrol</span>
            </AppButton>
            <AppButton variant="primary" size="sm" @click="$router.push('/pakan')">
              <span>Atur Pakan</span>
            </AppButton>
          </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
          <div class="p-4 rounded-md bg-surface-container-low border border-outline-variant/25 space-y-2">
            <div class="flex items-center justify-between">
              <div class="flex items-center gap-2">
                <AppIcon name="mode_heat" :size="20" class="text-primary" />
                <span class="text-label-lg font-bold text-on-surface">Heater</span>
              </div>
              <StatusChip
                :status="actuators.heater?.is_on ? 'normal' : 'unknown'"
                :label="actuators.heater?.is_on ? 'Aktif' : 'Siaga'"
              />
            </div>
            <p class="text-label-sm text-on-surface-variant">
              Mode: <strong class="text-on-surface">{{ actuators.heater?.mode === 'auto' ? 'Otomatis' : 'Manual' }}</strong>
            </p>
          </div>

          <div class="p-4 rounded-md bg-surface-container-low border border-outline-variant/25 space-y-2">
            <div class="flex items-center justify-between">
              <div class="flex items-center gap-2">
                <AppIcon name="water_pump" :size="20" class="text-secondary" />
                <span class="text-label-lg font-bold text-on-surface">Filter Air</span>
              </div>
              <StatusChip
                :status="actuators.filter?.is_on ? 'normal' : 'unknown'"
                :label="actuators.filter?.is_on ? 'Aktif' : 'Siaga'"
              />
            </div>
            <p class="text-label-sm text-on-surface-variant">
              Mode: <strong class="text-on-surface">{{ (actuators.filter?.mode || activePond.filter_mode) === 'cycle' ? 'Siklus' : 'Manual' }}</strong>
            </p>
          </div>

          <div class="p-4 rounded-md bg-surface-container-low border border-outline-variant/25 space-y-2">
            <div class="flex items-center justify-between">
              <div class="flex items-center gap-2">
                <AppIcon name="restaurant" :size="20" class="text-tertiary" />
                <span class="text-label-lg font-bold text-on-surface">Feeder Servo</span>
              </div>
              <StatusChip
                :status="actuators.feeder?.is_on ? 'normal' : 'info'"
                :label="actuators.feeder?.is_on ? 'Terbuka' : 'Siaga'"
              />
            </div>
            <p class="text-label-sm text-on-surface-variant tnum">
              <template v-if="activePond.grams_per_second">
                Kalibrasi: <strong class="text-on-surface">{{ activePond.grams_per_second }} g/dtk</strong>
              </template>
              <template v-else>Belum dikalibrasi (durasi detik)</template>
            </p>
          </div>
        </div>
      </AppCard>

      <!-- Catatan Panen & Ikan Terjual -->
      <HarvestSection
        :pond-id="activePond.id"
        :pond-name="activePond.name"
      />
    </template>

    <AddPondModal
      :open="addPondOpen"
      @close="addPondOpen = false"
      @created="handlePondCreated"
    />

    <DeletePondModal
      :open="deletePondOpen"
      :pond="activePond"
      @close="deletePondOpen = false"
    />
  </div>
</template>

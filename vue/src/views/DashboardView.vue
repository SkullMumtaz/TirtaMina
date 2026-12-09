<script setup>
import { computed, ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import { pondsApi } from '@/api/ponds';
import { alertsApi } from '@/api/alerts';
import { usePondStore } from '@/stores/pond';
import { useAlertsStore } from '@/stores/alerts';
import { usePolling } from '@/composables/usePolling';
import {
  formatIdealRange,
  formatMetricValue,
  formatRelativeTime,
  formatWibDateTime,
  formatWibTime,
} from '@/composables/useFormat';
import AppButton from '@/components/ui/AppButton.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import AppSkeleton from '@/components/ui/AppSkeleton.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import ErrorState from '@/components/ui/ErrorState.vue';
import StatusChip from '@/components/ui/StatusChip.vue';
import SensorCard from '@/components/sensors/SensorCard.vue';
import TrendChart from '@/components/charts/TrendChart.vue';
import AddPondModal from '@/components/pond/AddPondModal.vue';

const ALL_METRICS = 'ph,water_temp_c,air_temp_c,humidity_pct,water_level_cm';

const pondStore = usePondStore();
const alertsStore = useAlertsStore();

const chartRange = ref('24h');
const chartReadings = ref([]);
const sparklineReadings = ref([]);
const recentAlerts = ref([]);

const latestError = ref('');
const readingsLoading = ref(false);
const readingsError = ref('');
const alertsLoading = ref(false);
const alertsError = ref('');
const markingAllRead = ref(false);
const addPondOpen = ref(false);

const activePondId = computed(() => pondStore.selectedPond?.id || null);

// Only display `latest` when it matches the currently selected pond.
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

const isDeviceOffline = computed(() => Boolean(device.value && !device.value.is_online));

const sparklineSeries = computed(() => {
  const rows = sparklineReadings.value;
  return {
    ph: rows.map((r) => r.ph),
    water_temp_c: rows.map((r) => r.water_temp_c),
    humidity_pct: rows.map((r) => r.humidity_pct),
    water_level_cm: rows.map((r) => r.water_level_cm),
  };
});

const dhtStatus = computed(() => {
  if (!reading.value) return { status: 'unknown', label: 'Tidak Diketahui' };
  const hasAir = reading.value.air_temp_c !== null && reading.value.air_temp_c !== undefined;
  const hasHum = reading.value.humidity_pct !== null && reading.value.humidity_pct !== undefined;
  if (hasAir || hasHum) {
    return { status: 'info', label: 'DHT22 Aktif' };
  }
  return { status: 'unknown', label: 'Sensor Kosong' };
});

const airTempText = computed(() => {
  const formatted = formatMetricValue(reading.value?.air_temp_c, 1);
  return formatted === '—' ? '—' : `${formatted} °C`;
});

const heaterState = computed(() => actuators.value?.heater || null);
const filterState = computed(() => actuators.value?.filter || null);
const feederState = computed(() => actuators.value?.feeder || null);

const activeActuatorCount = computed(() => {
  return [heaterState.value, filterState.value, feederState.value].filter((a) => a?.is_on).length;
});

const levelCritMin = computed(() => {
  const val = thresholds.value?.water_level_cm?.crit_min;
  return val !== null && val !== undefined ? Number(val) : null;
});

const tempCritMax = computed(() => {
  const val = thresholds.value?.water_temp_c?.crit_max;
  return val !== null && val !== undefined ? Number(val) : null;
});

const heaterInterlockReason = computed(() => {
  if (!reading.value) return '';
  if (reading.value.water_level_cm === null || reading.value.water_level_cm === undefined) {
    return 'Interlock: data tinggi air tidak tersedia.';
  }
  if (levelCritMin.value !== null && Number(reading.value.water_level_cm) < levelCritMin.value) {
    return `Interlock aktif: tinggi air di bawah batas kritis (${levelCritMin.value} cm).`;
  }
  if (reading.value.water_temp_c === null || reading.value.water_temp_c === undefined) {
    return 'Interlock: data suhu air tidak tersedia.';
  }
  if (tempCritMax.value !== null && Number(reading.value.water_temp_c) >= tempCritMax.value) {
    return `Interlock aktif: suhu air mencapai batas kritis (${tempCritMax.value}°C).`;
  }
  return '';
});

const filterInterlockReason = computed(() => {
  if (!reading.value) return '';
  if (reading.value.water_level_cm === null || reading.value.water_level_cm === undefined) {
    return 'Interlock: data tinggi air tidak tersedia.';
  }
  if (levelCritMin.value !== null && Number(reading.value.water_level_cm) < levelCritMin.value) {
    return `Interlock aktif: tinggi air di bawah batas kritis (${levelCritMin.value} cm).`;
  }
  return '';
});

const hasUnreadPondAlerts = computed(
  () =>
    (latest.value?.unread_alerts_count || 0) > 0 ||
    recentAlerts.value.some((a) => !a.is_read),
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

let readingsSeq = 0;

async function fetchChartAndSparkline(pondId, range, signal) {
  if (!pondId) return;
  const seq = ++readingsSeq;
  const showSpinner = !chartReadings.value.length;
  if (showSpinner) readingsLoading.value = true;
  readingsError.value = '';

  try {
    const { from, to, interval } = getRangeParams(range);

    if (range === '1h') {
      const res = await pondsApi.getReadings(
        pondId,
        { from, to, interval: 'raw', metrics: ALL_METRICS, limit: 180 },
        { signal },
      );
      if (seq !== readingsSeq || activePondId.value !== pondId) return;
      const rows = res.data || [];
      chartReadings.value = rows;
      sparklineReadings.value = rows.slice(-24);
      return;
    }

    const [chartRes, sparkRes] = await Promise.all([
      pondsApi.getReadings(
        pondId,
        { from, to, interval, metrics: 'ph,water_temp_c', limit: 200 },
        { signal },
      ),
      pondsApi.getReadings(
        pondId,
        { interval: 'raw', metrics: ALL_METRICS, limit: 24 },
        { signal },
      ),
    ]);

    if (seq !== readingsSeq || activePondId.value !== pondId) return;

    let chartRows = chartRes.data || [];
    // If hourly aggregation has not run yet for 24h view, fall back to raw points.
    if (range === '24h' && chartRows.length === 0) {
      const rawFallback = await pondsApi.getReadings(
        pondId,
        { from, to, interval: 'raw', metrics: 'ph,water_temp_c', limit: 500 },
        { signal },
      );
      if (seq !== readingsSeq || activePondId.value !== pondId) return;
      chartRows = rawFallback.data || [];
    }

    chartReadings.value = chartRows;
    sparklineReadings.value = sparkRes.data || [];
  } catch (err) {
    if (err?.name === 'AbortError' || seq !== readingsSeq) return;
    readingsError.value = err?.message || 'Gagal memuat riwayat sensor.';
  } finally {
    if (seq === readingsSeq) {
      readingsLoading.value = false;
    }
  }
}

async function fetchRecentAlerts(pondId, signal) {
  if (!pondId) return;
  if (!recentAlerts.value.length) alertsLoading.value = true;
  alertsError.value = '';
  try {
    const res = await alertsApi.list({ pond_id: pondId, per_page: 4 }, { signal });
    if (activePondId.value !== pondId) return;
    recentAlerts.value = res.data || [];
  } catch (err) {
    if (err?.name === 'AbortError') return;
    alertsError.value = err?.message || 'Gagal memuat daftar peringatan.';
  } finally {
    alertsLoading.value = false;
  }
}

async function pollDashboard(signal) {
  const pondId = activePondId.value;
  if (!pondId) return;

  const latestPromise = pondStore
    .fetchLatest(pondId, { signal })
    .then(() => {
      if (activePondId.value === pondId) {
        latestError.value = '';
      }
    })
    .catch((err) => {
      if (err?.name !== 'AbortError' && activePondId.value === pondId) {
        latestError.value = err?.message || 'Gagal memuat data terbaru kolam.';
      }
      throw err;
    });

  await Promise.allSettled([
    latestPromise,
    fetchChartAndSparkline(pondId, chartRange.value, signal),
    fetchRecentAlerts(pondId, signal),
  ]);

  // Rethrow latestPromise failure so usePolling applies exponential backoff.
  await latestPromise;
}

const polling = usePolling(pollDashboard, { intervalMs: 10000, maxBackoffMs: 60000 });

watch(
  activePondId,
  (newId, oldId) => {
    if (!newId) {
      polling.stop();
      return;
    }
    if (newId !== oldId) {
      latestError.value = '';
      readingsError.value = '';
      alertsError.value = '';
      chartReadings.value = [];
      sparklineReadings.value = [];
      recentAlerts.value = [];
      polling.start(true);
    }
  },
  { immediate: true },
);

watch(chartRange, (newRange) => {
  if (!activePondId.value) return;
  chartReadings.value = [];
  fetchChartAndSparkline(activePondId.value, newRange);
});

function retryDashboard() {
  latestError.value = '';
  polling.refresh();
}

async function handleMarkAlertRead(alert) {
  if (!alert || alert.is_read) return;
  try {
    await alertsApi.markRead(alert.id);
    alert.is_read = true;
    alertsStore.setUnreadCount(Math.max(0, alertsStore.unreadCount - 1));
  } catch {
    // Keep silent if single mark-read fails; user can retry from /notifikasi
  }
}

async function handleMarkAllRead() {
  if (!activePondId.value || markingAllRead.value) return;
  markingAllRead.value = true;
  try {
    await alertsApi.markAllRead(activePondId.value);
    recentAlerts.value = recentAlerts.value.map((a) => ({ ...a, is_read: true }));
    if (latest.value) {
      latest.value.unread_alerts_count = 0;
    }
    alertsStore.setUnreadCount(0);
  } finally {
    markingAllRead.value = false;
  }
}

const ALERT_TYPE_LABELS = {
  threshold: 'Batas Parameter',
  offline: 'Perangkat Offline',
  sensor_fault: 'Gangguan Sensor',
  command_failed: 'Perintah Gagal',
  interlock: 'Interlock Aktif',
};

function alertStyle(severity) {
  switch (severity) {
    case 'danger':
      return {
        box: 'bg-danger/10 border-danger/30',
        title: 'text-danger',
        icon: 'error',
      };
    case 'warning':
      return {
        box: 'bg-warning/15 border-warning/30',
        title: 'text-warning-text',
        icon: 'warning',
      };
    default:
      return {
        box: 'bg-surface-container-low border-primary/20',
        title: 'text-primary',
        icon: 'info',
      };
  }
}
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
      description="Tambahkan kolam pertama Anda untuk mulai memantau kualitas air, sensor, dan kontrol perangkat."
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
      <div class="space-y-5">
        <div class="grid grid-cols-2 xl:grid-cols-4 gap-2.5 md:gap-gutter-desktop">
          <div
            v-for="n in 4"
            :key="n"
            class="bg-surface-container-lowest rounded-lg p-4 md:p-5 border border-secondary-fixed-dim/25 shadow-soft"
          >
            <AppSkeleton :lines="3" height-class="h-5" />
          </div>
        </div>
        <div class="bg-surface-container-lowest rounded-lg p-5 border border-secondary-fixed-dim/25 shadow-soft">
          <AppSkeleton :lines="5" height-class="h-8" />
        </div>
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 md:gap-gutter-desktop">
          <div class="lg:col-span-7 bg-surface-container-lowest rounded-lg p-5 border border-secondary-fixed-dim/25 shadow-soft">
            <AppSkeleton :lines="4" height-class="h-10" />
          </div>
          <div class="lg:col-span-5 bg-surface-container-lowest rounded-lg p-5 border border-secondary-fixed-dim/25 shadow-soft">
            <AppSkeleton :lines="4" height-class="h-10" />
          </div>
        </div>
      </div>
    </template>

    <!-- Initial latest error (no cached data yet) -->
    <ErrorState
      v-else-if="latestError && !latest"
      title="Gagal memuat data kolam"
      :message="latestError"
      @retry="retryDashboard"
    />

    <!-- Main Dashboard content -->
    <template v-else-if="activePond">
      <!-- Status & sync banners -->
      <div
        v-if="isDeviceOffline"
        role="status"
        class="rounded-lg bg-warning/15 border border-warning/35 px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2"
      >
        <div class="flex items-start gap-2.5">
          <AppIcon name="warning" :size="20" class="text-warning-text shrink-0 mt-0.5" />
          <div class="text-body-sm">
            <p class="font-semibold text-on-surface">
              Perangkat {{ device.name }} sedang offline
            </p>
            <p class="text-on-surface-variant text-label-sm mt-0.5">
              Terakhir terhubung:
              <span class="font-medium text-on-surface tnum">
                {{ formatWibDateTime(device.last_seen_at) }}
              </span>
              • Mode otomatis, jadwal pakan, dan interlock tetap berjalan lokal di ESP32.
            </p>
          </div>
        </div>
        <StatusChip status="offline" class="self-start sm:self-center" />
      </div>

      <div
        v-else-if="latest && !device"
        class="rounded-lg bg-surface-container-low border border-outline-variant/40 px-4 py-3 flex items-center gap-2.5 text-body-sm text-on-surface-variant"
      >
        <AppIcon name="router" :size="20" class="text-primary shrink-0" />
        <span>Kolam ini belum ditautkan ke perangkat ESP32.</span>
      </div>

      <div
        v-if="latest && !reading"
        class="rounded-lg bg-surface-container-low border border-outline-variant/40 px-4 py-3 flex items-center gap-2.5 text-body-sm text-on-surface-variant"
      >
        <AppIcon name="sensors" :size="20" class="text-primary shrink-0" />
        <span>Belum ada data telemetri yang masuk dari perangkat ESP32 untuk kolam ini.</span>
      </div>

      <div
        v-if="latestError && latest"
        role="alert"
        class="rounded-lg bg-danger/10 border border-danger/25 px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 text-body-sm"
      >
        <div class="flex items-center gap-2 text-danger">
          <AppIcon name="error" :size="18" class="shrink-0" />
          <span>Pembaruan otomatis terganggu ({{ latestError }}). Mencoba ulang otomatis...</span>
        </div>
        <AppButton variant="secondary" size="sm" @click="polling.refresh">
          <AppIcon name="refresh" :size="16" />
          <span>Muat Ulang</span>
        </AppButton>
      </div>

      <!-- Section 1: 4 Sensor Cards -->
      <section>
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-3 md:mb-4">
          <div>
            <div class="flex flex-wrap items-center gap-2">
              <h2 class="text-label-lg md:text-headline-sm font-bold text-on-surface">
                Status Parameter · {{ activePond.name }}
              </h2>
              <span
                v-if="activePond.species"
                class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-surface-container text-primary text-label-sm font-semibold"
              >
                {{ activePond.species.name }}
              </span>
            </div>
            <p class="text-label-sm md:text-body-sm text-on-surface-variant mt-0.5">
              Telemetri fisik &amp; kualitas air kolam
              <span v-if="activePond.species && activePond.species.is_verified === false">
                • Ambang spesies masih placeholder (belum diverifikasi)
              </span>
            </p>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <span
              class="inline-flex items-center gap-1.5 text-label-sm text-on-surface-variant bg-surface-container-lowest border border-outline-variant/30 px-3 py-1.5 rounded-full tnum"
            >
              <AppIcon name="schedule" :size="15" class="text-primary" />
              <span v-if="reading?.recorded_at">
                Update: {{ formatWibDateTime(reading.recorded_at) }}
              </span>
              <span v-else>Belum ada pembaruan</span>
            </span>

            <button
              type="button"
              class="inline-flex items-center gap-1.5 min-h-[44px] md:min-h-[36px] px-3 py-1.5 rounded-full bg-surface-container text-primary text-label-sm font-semibold hover:bg-surface-container-high transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
              :title="polling.isPaused.value ? 'Polling dijeda saat tab tidak aktif' : 'Polling aktif tiap 10 detik'"
              @click="polling.refresh"
            >
              <AppIcon
                name="refresh"
                :size="15"
                :class="polling.isFetching.value ? 'animate-spin' : ''"
              />
              <span>{{ polling.isPaused.value ? 'Dijeda' : 'Segarkan' }}</span>
            </button>
          </div>
        </div>

        <div class="grid grid-cols-2 xl:grid-cols-4 gap-2.5 md:gap-gutter-desktop">
          <SensorCard
            title="pH Air"
            sensor-hint="Sensor pH"
            :value="reading?.ph"
            :decimals="2"
            unit="pH"
            :status="statuses.ph || 'unknown'"
            :ideal-text="formatIdealRange(thresholds.ph, 'pH', 1)"
            :sparkline-values="sparklineSeries.ph"
            :offline="isDeviceOffline"
          />

          <SensorCard
            title="Suhu Air"
            sensor-hint="DS18B20"
            :value="reading?.water_temp_c"
            :decimals="1"
            unit="°C"
            :status="statuses.water_temp_c || 'unknown'"
            :ideal-text="formatIdealRange(thresholds.water_temp_c, '°C', 1)"
            :sparkline-values="sparklineSeries.water_temp_c"
            :offline="isDeviceOffline"
          />

          <SensorCard
            title="Kelembapan &amp; Udara"
            sensor-hint="DHT22"
            :value="reading?.humidity_pct"
            :decimals="0"
            unit="% RH"
            :status="dhtStatus.status"
            :status-label="dhtStatus.label"
            secondary-label="Suhu Udara"
            :secondary-value="airTempText"
            ideal-text="Sensor lingkungan • Informasi"
            :sparkline-values="sparklineSeries.humidity_pct"
            :offline="isDeviceOffline"
          />

          <SensorCard
            title="Tinggi Air"
            sensor-hint="JSN-SR04T"
            :value="reading?.water_level_cm"
            :decimals="1"
            unit="cm"
            :status="statuses.water_level_cm || 'unknown'"
            :ideal-text="formatIdealRange(thresholds.water_level_cm, 'cm', 0)"
            :sparkline-values="sparklineSeries.water_level_cm"
            :offline="isDeviceOffline"
          />
        </div>
      </section>

      <!-- Section 2: Trend Chart (pH + Suhu Air) -->
      <TrendChart
        v-model:range="chartRange"
        :readings="chartReadings"
        :pond-name="activePond.name"
        :species-name="activePond.species?.name"
        :thresholds="thresholds"
        :loading="readingsLoading"
        :error="readingsError"
        @retry="fetchChartAndSparkline(activePond.id, chartRange)"
      />

      <!-- Section 3 & 4: Actuator Summary + Recent Alerts -->
      <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 md:gap-gutter-desktop">
        <!-- Actuator Summary -->
        <section
          class="lg:col-span-7 bg-surface-container-lowest rounded-lg p-4 md:p-6 border border-secondary-fixed-dim/25 shadow-soft flex flex-col justify-between"
        >
          <div>
            <div class="flex items-center justify-between gap-3 mb-4 md:mb-5">
              <div>
                <h3 class="text-headline-sm font-bold text-on-surface">
                  Ringkasan Aktuator Kolam
                </h3>
                <p class="text-body-sm text-on-surface-variant">
                  Status relai heater, filter, dan feeder pakan
                </p>
              </div>
              <span
                class="px-3 py-1 rounded-full bg-surface-container text-primary text-label-sm font-bold shrink-0 tnum"
              >
                Aktif: {{ activeActuatorCount }}/3
              </span>
            </div>

            <div class="space-y-3">
              <!-- Heater -->
              <div
                class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 p-3.5 rounded-md bg-surface-container-low border border-outline-variant/20"
              >
                <div class="flex items-start sm:items-center gap-3">
                  <div
                    class="w-10 h-10 rounded-md bg-surface-container text-primary flex items-center justify-center shrink-0"
                  >
                    <AppIcon name="thermostat" :size="22" />
                  </div>
                  <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                      <h4 class="text-label-lg font-bold text-on-surface">
                        Heater (Pemanas Air)
                      </h4>
                      <StatusChip
                        :status="heaterState?.is_on ? 'normal' : 'unknown'"
                        :label="heaterState?.is_on ? 'Aktif' : 'Siaga'"
                      />
                    </div>
                    <p class="text-label-sm text-on-surface-variant mt-0.5 tnum">
                      <template
                        v-if="
                          heaterState?.mode === 'auto' &&
                          activePond.heater_on_below_c != null &&
                          activePond.heater_off_above_c != null
                        "
                      >
                        Mode Otomatis • Nyala &lt; {{ activePond.heater_on_below_c }}°C, Mati &gt;
                        {{ activePond.heater_off_above_c }}°C
                      </template>
                      <template v-else>
                        Mode {{ heaterState?.mode === 'auto' ? 'Otomatis' : 'Manual' }}
                      </template>
                    </p>
                    <p v-if="heaterInterlockReason" class="text-label-sm text-danger font-medium mt-0.5">
                      {{ heaterInterlockReason }}
                    </p>
                  </div>
                </div>

                <span
                  class="self-start sm:self-center px-2.5 py-1 rounded-full bg-surface-container-lowest border border-outline-variant/30 text-label-sm font-semibold text-primary shrink-0"
                >
                  {{ heaterState?.mode === 'auto' ? 'Otomatis' : 'Manual' }}
                </span>
              </div>

              <!-- Filter -->
              <div
                class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 p-3.5 rounded-md bg-surface-container-low border border-outline-variant/20"
              >
                <div class="flex items-start sm:items-center gap-3">
                  <div
                    class="w-10 h-10 rounded-md bg-surface-container text-secondary flex items-center justify-center shrink-0"
                  >
                    <AppIcon name="water_pump" :size="22" />
                  </div>
                  <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                      <h4 class="text-label-lg font-bold text-on-surface">Filter Air</h4>
                      <StatusChip
                        :status="filterState?.is_on ? 'normal' : 'unknown'"
                        :label="filterState?.is_on ? 'Aktif' : 'Siaga'"
                      />
                    </div>
                    <p class="text-label-sm text-on-surface-variant mt-0.5 tnum">
                      <template v-if="(filterState?.mode || activePond.filter_mode) === 'cycle'">
                        Mode Siklus • Nyala {{ activePond.filter_on_min }} menit tiap
                        {{ activePond.filter_every_h }} jam
                      </template>
                      <template v-else>Mode Manual</template>
                    </p>
                    <p v-if="filterInterlockReason" class="text-label-sm text-danger font-medium mt-0.5">
                      {{ filterInterlockReason }}
                    </p>
                  </div>
                </div>

                <span
                  class="self-start sm:self-center px-2.5 py-1 rounded-full bg-surface-container-lowest border border-outline-variant/30 text-label-sm font-semibold text-secondary shrink-0"
                >
                  {{ (filterState?.mode || activePond.filter_mode) === 'cycle' ? 'Siklus' : 'Manual' }}
                </span>
              </div>

              <!-- Feeder -->
              <div
                class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 p-3.5 rounded-md bg-surface-container-low border border-outline-variant/20"
              >
                <div class="flex items-start sm:items-center gap-3">
                  <div
                    class="w-10 h-10 rounded-md bg-surface-container text-tertiary flex items-center justify-center shrink-0"
                  >
                    <AppIcon name="restaurant" :size="22" />
                  </div>
                  <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                      <h4 class="text-label-lg font-bold text-on-surface">
                        Feeder (Gerbang Pakan)
                      </h4>
                      <StatusChip
                        :status="feederState?.is_on ? 'normal' : 'unknown'"
                        :label="feederState?.is_on ? 'Aktif' : 'Siaga'"
                      />
                    </div>
                    <p class="text-label-sm text-on-surface-variant mt-0.5 tnum">
                      Maks {{ activePond.feed_max_per_day }}x/hari • Jeda
                      {{ activePond.feed_min_gap_min }} mnt • Maks
                      {{ activePond.feed_max_duration_s }} dtk
                    </p>
                    <p class="text-label-sm text-on-surface-variant mt-0.5">
                      <template v-if="activePond.grams_per_second">
                        Kalibrasi: estimasi {{ activePond.grams_per_second }} g/detik
                      </template>
                      <template v-else>
                        Belum dikalibrasi (porsi berdasarkan durasi bukaan)
                      </template>
                    </p>
                  </div>
                </div>

                <RouterLink
                  to="/pakan"
                  class="inline-flex items-center justify-center gap-1.5 min-h-[44px] px-4 py-2 rounded bg-primary-container text-on-primary text-label-md font-semibold hover:bg-primary transition-colors shrink-0"
                >
                  <AppIcon name="restaurant" :size="16" />
                  <span>Atur Pakan</span>
                </RouterLink>
              </div>
            </div>
          </div>

          <div class="mt-4 space-y-3">
            <div
              class="p-3 rounded-md bg-surface-container border border-secondary-container/40 flex items-start gap-2.5"
            >
              <AppIcon name="shield" :size="20" class="text-secondary shrink-0 mt-0.5" />
              <p class="text-label-sm text-on-surface-variant leading-snug">
                <template v-if="levelCritMin !== null">
                  Pemanas &amp; filter terkunci otomatis apabila tinggi air &lt;
                  <strong class="text-on-surface tnum">{{ levelCritMin }} cm</strong>
                  atau sensor level bermasalah.
                </template>
                <template v-else>
                  Interlock pengaman pemanas &amp; filter berjalan aktif di perangkat ESP32 dan server.
                </template>
              </p>
            </div>

            <div class="pt-2 border-t border-outline-variant/20 flex flex-wrap items-center justify-between gap-2 text-label-sm">
              <RouterLink
                to="/kolam"
                class="inline-flex items-center gap-1 text-on-surface-variant hover:text-primary font-medium min-h-[44px] md:min-h-[36px]"
              >
                <span>Detail Kolam &amp; Ambang</span>
                <AppIcon name="chevron_right" :size="16" />
              </RouterLink>
              <RouterLink
                to="/kontrol"
                class="inline-flex items-center gap-1 text-primary font-semibold hover:underline min-h-[44px] md:min-h-[36px]"
              >
                <span>Buka Kontrol Aktuator</span>
                <AppIcon name="chevron_right" :size="16" />
              </RouterLink>
            </div>
          </div>
        </section>

        <!-- Recent Alerts -->
        <section
          class="lg:col-span-5 bg-surface-container-lowest rounded-lg p-4 md:p-6 border border-secondary-fixed-dim/25 shadow-soft flex flex-col justify-between"
        >
          <div>
            <div class="flex items-center justify-between gap-2 mb-4">
              <div class="flex items-center gap-2 min-w-0">
                <h3 class="text-headline-sm font-bold text-on-surface truncate">
                  Peringatan Terkini
                </h3>
                <span
                  class="px-2 py-0.5 rounded bg-secondary-fixed text-primary font-bold text-[11px] shrink-0"
                >
                  In-App
                </span>
              </div>

              <div class="flex items-center gap-3 shrink-0">
                <button
                  v-if="hasUnreadPondAlerts"
                  type="button"
                  :disabled="markingAllRead"
                  class="min-h-[36px] text-label-sm font-semibold text-primary hover:underline disabled:opacity-50"
                  @click="handleMarkAllRead"
                >
                  {{ markingAllRead ? 'Menandai...' : 'Tandai Dibaca' }}
                </button>
                <RouterLink
                  to="/notifikasi"
                  class="inline-flex items-center min-h-[36px] text-label-sm font-semibold text-primary hover:underline"
                >
                  Lihat Semua
                </RouterLink>
              </div>
            </div>

            <div v-if="alertsLoading && !recentAlerts.length" class="py-4">
              <AppSkeleton :lines="3" height-class="h-14" />
            </div>

            <ErrorState
              v-else-if="alertsError && !recentAlerts.length"
              title="Gagal memuat peringatan"
              :message="alertsError"
              @retry="fetchRecentAlerts(activePond.id)"
            />

            <EmptyState
              v-else-if="!recentAlerts.length"
              icon="check_circle"
              title="Belum ada peringatan"
              description="Semua parameter dan perangkat pada kolam ini terpantau stabil."
            />

            <div v-else class="space-y-2.5">
              <div
                v-for="alert in recentAlerts"
                :key="alert.id"
                class="p-3 rounded-md border flex items-start gap-2.5 transition-colors"
                :class="[
                  alertStyle(alert.severity).box,
                  !alert.is_read ? 'cursor-pointer hover:opacity-95' : 'opacity-90',
                ]"
                @click="handleMarkAlertRead(alert)"
              >
                <AppIcon
                  :name="alertStyle(alert.severity).icon"
                  :size="20"
                  class="mt-0.5 shrink-0"
                  :class="alertStyle(alert.severity).title"
                />
                <div class="min-w-0 flex-1">
                  <div class="flex items-center justify-between gap-2">
                    <div class="flex items-center gap-1.5 min-w-0">
                      <span
                        v-if="!alert.is_read"
                        class="w-2 h-2 rounded-full bg-primary shrink-0"
                        title="Belum dibaca"
                      />
                      <h4
                        class="text-label-md font-bold truncate"
                        :class="alertStyle(alert.severity).title"
                      >
                        {{ ALERT_TYPE_LABELS[alert.type] || 'Peringatan Sistem' }}
                      </h4>
                    </div>
                    <span class="text-[11px] text-on-surface-variant font-medium shrink-0 tnum">
                      {{ formatRelativeTime(alert.opened_at) }}
                    </span>
                  </div>

                  <p class="text-body-sm text-on-surface mt-1 leading-snug">
                    {{ alert.message }}
                  </p>

                  <div class="flex items-center justify-between gap-2 mt-1.5 text-[11px] text-on-surface-variant tnum">
                    <span>{{ formatWibTime(alert.opened_at) }}</span>
                    <span
                      v-if="alert.resolved_at"
                      class="px-1.5 py-0.5 rounded bg-secondary-container text-on-surface font-semibold"
                    >
                      Selesai
                    </span>
                  </div>
                </div>
              </div>
            </div>
          </div>
        </section>
      </div>
    </template>

    <AddPondModal
      :open="addPondOpen"
      @close="addPondOpen = false"
    />
  </div>
</template>

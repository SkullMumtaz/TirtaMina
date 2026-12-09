<script setup>
import { computed, onUnmounted, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { pondsApi } from '@/api/ponds';
import { usePondStore } from '@/stores/pond';
import { formatMetricValue, formatWibDateTime, getWibDateKey } from '@/composables/useFormat';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import AppSkeleton from '@/components/ui/AppSkeleton.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import ErrorState from '@/components/ui/ErrorState.vue';
import HistoryChart from '@/components/history/HistoryChart.vue';
import AddPondModal from '@/components/pond/AddPondModal.vue';

const SENSORS = [
  { key: 'ph', label: 'pH Air', unit: 'pH', decimals: 2 },
  { key: 'water_temp_c', label: 'Suhu Air', unit: '°C', decimals: 1 },
  { key: 'air_temp_c', label: 'Suhu Udara', unit: '°C', decimals: 1 },
  { key: 'humidity_pct', label: 'Kelembapan', unit: '% RH', decimals: 0 },
  { key: 'water_level_cm', label: 'Tinggi Air', unit: 'cm', decimals: 1 },
];

const PRESETS = [
  { key: '24h', label: '24 Jam', hours: 24 },
  { key: '7d', label: '7 Hari', hours: 24 * 7 },
  { key: '30d', label: '30 Hari', hours: 24 * 30 },
];

const router = useRouter();
const pondStore = usePondStore();
const addPondOpen = ref(false);

function handlePondCreated(payload) {
  if (payload?.isFirstPond) {
    router.push('/');
  }
}

const activePondId = computed(() => pondStore.selectedPond?.id || null);
const activePond = computed(() => pondStore.selectedPond || null);

const preset = ref('24h');
const todayWib = getWibDateKey(new Date());
const yesterdayWib = getWibDateKey(new Date(Date.now() - 24 * 3600 * 1000));
const fromDate = ref(yesterdayWib);
const toDate = ref(todayWib);
const intervalMode = ref('auto'); // 'auto' | 'raw' | 'hour' | 'day'
const selectedMetrics = ref(['ph', 'water_temp_c', 'water_level_cm']);

const chartReadings = ref([]);
const chartIntervalUsed = ref('raw');
const chartTruncated = ref(false);
const chartLoading = ref(false);
const chartError = ref('');

const tableRows = ref([]);
const tableMeta = ref(null);
const tablePage = ref(1);
const tablePerPage = ref(15);
const tableLoading = ref(false);
const tableError = ref('');

const exporting = ref(false);
const exportError = ref('');
const dateValidationError = ref('');

let debounceTimer = null;
let fetchAbort = null;
let tableAbort = null;
let fetchSeq = 0;
let tableSeq = 0;

const selectedSensorDefs = computed(() =>
  SENSORS.filter((s) => selectedMetrics.value.includes(s.key)),
);

const resolvedDateRange = computed(() => {
  const now = new Date();
  if (preset.value !== 'custom') {
    const match = PRESETS.find((p) => p.key === preset.value) || PRESETS[0];
    const from = new Date(now.getTime() - match.hours * 3600 * 1000);
    return {
      valid: true,
      fromIso: from.toISOString(),
      toIso: now.toISOString(),
      hours: match.hours,
      label: `${match.label} terakhir`,
    };
  }

  if (!fromDate.value || !toDate.value) {
    return { valid: false, error: 'Pilih tanggal mulai dan tanggal akhir.' };
  }
  const from = new Date(`${fromDate.value}T00:00:00+07:00`);
  const to = new Date(`${toDate.value}T23:59:59+07:00`);
  if (Number.isNaN(from.getTime()) || Number.isNaN(to.getTime())) {
    return { valid: false, error: 'Format tanggal tidak valid.' };
  }
  if (from.getTime() > to.getTime()) {
    return { valid: false, error: 'Tanggal mulai tidak boleh melebihi tanggal akhir.' };
  }
  const hours = (to.getTime() - from.getTime()) / (3600 * 1000);
  return {
    valid: true,
    fromIso: from.toISOString(),
    toIso: to.toISOString(),
    hours,
    label: `${fromDate.value} – ${toDate.value}`,
  };
});

const effectiveChartInterval = computed(() => {
  if (intervalMode.value !== 'auto') return intervalMode.value;
  const hours = resolvedDateRange.value?.hours || 24;
  if (hours <= 48) return 'raw';
  if (hours <= 24 * 14) return 'hour';
  return 'day';
});

const summaryCards = computed(() => {
  const rows = chartReadings.value;
  return selectedSensorDefs.value.slice(0, 3).map((sensor) => {
    const vals = rows
      .map((r) => r[sensor.key])
      .filter((v) => v !== null && v !== undefined && Number.isFinite(Number(v)))
      .map(Number);

    if (!vals.length) {
      return {
        key: sensor.key,
        label: `Rata-rata ${sensor.label}`,
        value: '—',
        unit: sensor.unit,
        rangeText: 'Belum ada data',
      };
    }

    const avg = vals.reduce((sum, v) => sum + v, 0) / vals.length;
    const min = Math.min(...vals);
    const max = Math.max(...vals);

    return {
      key: sensor.key,
      label: `Rata-rata ${sensor.label}`,
      value: avg.toFixed(sensor.decimals),
      unit: sensor.unit,
      rangeText: `Min ${min.toFixed(sensor.decimals)} · Maks ${max.toFixed(sensor.decimals)}`,
    };
  });
});

function abortPendingRequests() {
  if (fetchAbort) {
    fetchAbort.abort();
    fetchAbort = null;
  }
  if (tableAbort) {
    tableAbort.abort();
    tableAbort = null;
  }
}

function clearDebounce() {
  if (debounceTimer !== null) {
    clearTimeout(debounceTimer);
    debounceTimer = null;
  }
}

function applyPreset(key) {
  preset.value = key;
  const match = PRESETS.find((p) => p.key === key);
  if (match) {
    const now = new Date();
    toDate.value = getWibDateKey(now);
    fromDate.value = getWibDateKey(new Date(now.getTime() - match.hours * 3600 * 1000));
  }
  tablePage.value = 1;
  scheduleDebouncedFetch();
}

function onCustomDateInput() {
  preset.value = 'custom';
  tablePage.value = 1;
  scheduleDebouncedFetch();
}

function onIntervalChange(val) {
  intervalMode.value = val;
  scheduleDebouncedFetch();
}

function toggleMetric(key) {
  const current = selectedMetrics.value;
  if (current.includes(key)) {
    if (current.length <= 1) return; // keep at least 1 active sensor
    selectedMetrics.value = current.filter((m) => m !== key);
  } else {
    selectedMetrics.value = SENSORS.map((s) => s.key).filter(
      (k) => k === key || current.includes(k),
    );
  }
  tablePage.value = 1;
  scheduleDebouncedFetch();
}

function selectAllMetrics() {
  selectedMetrics.value = SENSORS.map((s) => s.key);
  tablePage.value = 1;
  scheduleDebouncedFetch();
}

function scheduleDebouncedFetch() {
  clearDebounce();
  debounceTimer = setTimeout(() => {
    fetchHistoryAll();
  }, 300);
}

async function fetchHistoryAll() {
  clearDebounce();
  const pondId = activePondId.value;
  if (!pondId) return;

  const range = resolvedDateRange.value;
  if (!range.valid) {
    dateValidationError.value = range.error || 'Rentang tanggal tidak valid.';
    return;
  }
  dateValidationError.value = '';

  abortPendingRequests();
  fetchAbort = new AbortController();
  const signal = fetchAbort.signal;
  const seq = ++fetchSeq;
  const metricsCsv = selectedMetrics.value.join(',');
  const targetInterval = effectiveChartInterval.value;

  chartLoading.value = true;
  chartError.value = '';
  tableLoading.value = true;
  tableError.value = '';

  const chartPromise = (async () => {
    let usedInterval = targetInterval;
    let res = await pondsApi.getReadings(
      pondId,
      {
        from: range.fromIso,
        to: range.toIso,
        interval: targetInterval,
        metrics: metricsCsv,
        limit: 500,
      },
      { signal },
    );

    if (seq !== fetchSeq || activePondId.value !== pondId) return;

    let rows = res.data || [];
    let truncated = Boolean(res.meta?.truncated);

    // Fallback to raw points if hourly aggregation has not been generated yet
    if (targetInterval !== 'raw' && intervalMode.value === 'auto' && rows.length === 0) {
      usedInterval = 'raw';
      res = await pondsApi.getReadings(
        pondId,
        {
          from: range.fromIso,
          to: range.toIso,
          interval: 'raw',
          metrics: metricsCsv,
          limit: 500,
        },
        { signal },
      );
      if (seq !== fetchSeq || activePondId.value !== pondId) return;
      rows = res.data || [];
      truncated = Boolean(res.meta?.truncated);
    }

    chartReadings.value = rows;
    chartIntervalUsed.value = usedInterval;
    chartTruncated.value = truncated;
  })();

  const tablePromise = pondsApi.getReadings(
    pondId,
    {
      from: range.fromIso,
      to: range.toIso,
      interval: 'raw',
      metrics: metricsCsv,
      per_page: tablePerPage.value,
      page: tablePage.value,
    },
    { signal },
  );

  const [chartResult, tableResult] = await Promise.allSettled([chartPromise, tablePromise]);

  if (seq !== fetchSeq || activePondId.value !== pondId) return;

  if (chartResult.status === 'rejected') {
    const err = chartResult.reason;
    if (err?.name !== 'AbortError') {
      chartError.value = err?.message || 'Gagal memuat grafik data sensor.';
    }
  }
  chartLoading.value = false;

  if (tableResult.status === 'fulfilled') {
    tableRows.value = tableResult.value?.data || [];
    tableMeta.value = tableResult.value?.meta || null;
  } else {
    const err = tableResult.reason;
    if (err?.name !== 'AbortError') {
      tableError.value = err?.message || 'Gagal memuat tabel riwayat sensor.';
    }
  }
  tableLoading.value = false;
}

async function fetchTableOnly() {
  const pondId = activePondId.value;
  if (!pondId) return;
  const range = resolvedDateRange.value;
  if (!range.valid) return;

  if (tableAbort) {
    tableAbort.abort();
  }
  tableAbort = new AbortController();
  const seq = ++tableSeq;

  tableLoading.value = true;
  tableError.value = '';
  try {
    const res = await pondsApi.getReadings(
      pondId,
      {
        from: range.fromIso,
        to: range.toIso,
        interval: 'raw',
        metrics: selectedMetrics.value.join(','),
        per_page: tablePerPage.value,
        page: tablePage.value,
      },
      { signal: tableAbort.signal },
    );
    if (seq !== tableSeq || activePondId.value !== pondId) return;
    tableRows.value = res.data || [];
    tableMeta.value = res.meta || null;
  } catch (err) {
    if (err?.name === 'AbortError' || seq !== tableSeq) return;
    tableError.value = err?.message || 'Gagal memuat tabel riwayat.';
  } finally {
    if (seq === tableSeq) {
      tableLoading.value = false;
    }
  }
}

function goToPage(page) {
  tablePage.value = page;
  fetchTableOnly();
}

function changePerPage(perPageVal) {
  tablePerPage.value = Number(perPageVal) || 15;
  tablePage.value = 1;
  fetchTableOnly();
}

async function handleExportCsv() {
  const pondId = activePondId.value;
  if (!pondId || exporting.value) return;

  const range = resolvedDateRange.value;
  if (!range.valid) {
    exportError.value = range.error || 'Rentang tanggal tidak valid untuk ekspor.';
    return;
  }

  exporting.value = true;
  exportError.value = '';
  try {
    const { blob, filename } = await pondsApi.exportReadingsCsv(pondId, {
      from: range.fromIso,
      to: range.toIso,
      metrics: selectedMetrics.value.join(','),
    });

    const url = URL.createObjectURL(blob);
    const link = document.createElement('a');
    link.href = url;
    link.download = filename || `tirta-mina-kolam-${pondId}.csv`;
    document.body.appendChild(link);
    link.click();
    link.remove();
    setTimeout(() => URL.revokeObjectURL(url), 1000);
  } catch (err) {
    exportError.value = err?.message || 'Gagal mengunduh berkas CSV.';
  } finally {
    exporting.value = false;
  }
}

watch(
  activePondId,
  (newId, oldId) => {
    if (!newId) {
      clearDebounce();
      abortPendingRequests();
      return;
    }
    if (newId !== oldId) {
      tablePage.value = 1;
      chartReadings.value = [];
      tableRows.value = [];
      tableMeta.value = null;
      chartError.value = '';
      tableError.value = '';
      exportError.value = '';
      fetchHistoryAll();
    }
  },
  { immediate: true },
);

onUnmounted(() => {
  clearDebounce();
  abortPendingRequests();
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
      description="Tambahkan kolam pertama Anda untuk mulai mencatat riwayat sensor dan ekspor CSV."
    >
      <template #action>
        <AppButton variant="primary" @click="addPondOpen = true">
          <AppIcon name="add" :size="18" />
          <span>Tambah Kolam</span>
        </AppButton>
      </template>
    </EmptyState>

    <template v-else-if="activePond">
      <!-- Page Header -->
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-headline-sm md:text-headline-md font-bold text-on-surface">
              Riwayat &amp; Ekspor Data · {{ activePond.name }}
            </h2>
            <span
              v-if="activePond.species"
              class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-surface-container text-primary text-label-sm font-semibold"
            >
              {{ activePond.species.name }}
            </span>
          </div>
          <p class="text-label-sm md:text-body-sm text-on-surface-variant mt-0.5">
            Grafik historis, tabel data telemetri per sensor, dan ekspor CSV (waktu dalam WIB)
          </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
          <AppButton
            variant="secondary"
            size="sm"
            :disabled="chartLoading && tableLoading"
            @click="fetchHistoryAll"
          >
            <AppIcon
              name="refresh"
              :size="16"
              :class="chartLoading || tableLoading ? 'animate-spin' : ''"
            />
            <span>Segarkan</span>
          </AppButton>

          <AppButton
            variant="primary"
            size="sm"
            :loading="exporting"
            :disabled="!resolvedDateRange.valid"
            @click="handleExportCsv"
          >
            <AppIcon name="download" :size="16" />
            <span>Ekspor CSV</span>
          </AppButton>
        </div>
      </div>

      <!-- Export Error Banner -->
      <div
        v-if="exportError"
        role="alert"
        class="rounded-lg bg-danger/10 border border-danger/30 px-4 py-2.5 flex items-center justify-between gap-2 text-body-sm text-danger"
      >
        <div class="flex items-center gap-2">
          <AppIcon name="error" :size="18" class="shrink-0" />
          <span>{{ exportError }}</span>
        </div>
        <button
          type="button"
          class="text-label-sm font-semibold hover:underline"
          @click="exportError = ''"
        >
          Tutup
        </button>
      </div>

      <!-- Filter Panel -->
      <AppCard class="space-y-4">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-end">
          <!-- Presets & Date Range -->
          <div class="lg:col-span-8 space-y-2">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <span class="text-label-md font-semibold text-on-surface">Rentang Tanggal (WIB)</span>
              <div class="flex flex-wrap items-center gap-1.5">
                <button
                  v-for="p in PRESETS"
                  :key="p.key"
                  type="button"
                  class="min-h-[44px] md:min-h-[34px] px-3 py-1 rounded-full text-label-sm font-semibold transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                  :class="
                    preset === p.key
                      ? 'bg-primary-container text-on-primary'
                      : 'bg-surface-container-low text-on-surface-variant hover:text-on-surface'
                  "
                  @click="applyPreset(p.key)"
                >
                  {{ p.label }}
                </button>
                <span
                  v-if="preset === 'custom'"
                  class="px-3 py-1 rounded-full text-label-sm font-semibold bg-secondary-fixed text-primary"
                >
                  Kustom
                </span>
              </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
              <div>
                <label for="hist-from" class="block text-label-sm text-on-surface-variant mb-1">
                  Dari Tanggal
                </label>
                <input
                  id="hist-from"
                  v-model="fromDate"
                  type="date"
                  class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface tnum focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
                  @input="onCustomDateInput"
                />
              </div>
              <div>
                <label for="hist-to" class="block text-label-sm text-on-surface-variant mb-1">
                  Sampai Tanggal
                </label>
                <input
                  id="hist-to"
                  v-model="toDate"
                  type="date"
                  class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface tnum focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
                  @input="onCustomDateInput"
                />
              </div>
            </div>
            <p v-if="dateValidationError" class="text-label-sm text-danger font-medium">
              {{ dateValidationError }}
            </p>
          </div>

          <!-- Chart Resolution -->
          <div class="lg:col-span-4">
            <label for="hist-interval" class="block text-label-md font-semibold text-on-surface mb-1">
              Resolusi Grafik
            </label>
            <select
              id="hist-interval"
              :value="intervalMode"
              class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
              @change="onIntervalChange($event.target.value)"
            >
              <option value="auto">Otomatis (Sesuai Rentang)</option>
              <option value="raw">Data Mentah (Raw)</option>
              <option value="hour">Agregat Per Jam</option>
              <option value="day">Agregat Harian</option>
            </select>
          </div>
        </div>

        <!-- Sensor Filter Chips -->
        <div class="pt-3 border-t border-outline-variant/25 space-y-2">
          <div class="flex items-center justify-between gap-2">
            <span class="text-label-md font-semibold text-on-surface">Filter Sensor Aktif</span>
            <button
              v-if="selectedMetrics.length < SENSORS.length"
              type="button"
              class="text-label-sm font-semibold text-primary hover:underline"
              @click="selectAllMetrics"
            >
              Pilih Semua Sensor
            </button>
          </div>

          <div class="flex flex-wrap items-center gap-2">
            <button
              v-for="sensor in SENSORS"
              :key="sensor.key"
              type="button"
              :aria-pressed="selectedMetrics.includes(sensor.key)"
              class="min-h-[44px] md:min-h-[36px] inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full border text-label-md transition-all focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
              :class="
                selectedMetrics.includes(sensor.key)
                  ? 'bg-surface-container border-primary-container text-primary font-semibold'
                  : 'bg-surface-container-lowest border-outline-variant/50 text-on-surface-variant hover:border-primary/50'
              "
              @click="toggleMetric(sensor.key)"
            >
              <span
                class="w-2 h-2 rounded-full"
                :class="selectedMetrics.includes(sensor.key) ? 'bg-primary' : 'bg-outline-variant'"
              />
              <span>{{ sensor.label }}</span>
              <span class="text-label-sm opacity-75">({{ sensor.unit }})</span>
            </button>
          </div>
        </div>
      </AppCard>

      <!-- Summary Stat Cards -->
      <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 md:gap-gutter-desktop">
        <AppCard>
          <span class="block text-label-sm font-semibold text-on-surface-variant uppercase tracking-wide">
            Total Sampel Tabel
          </span>
          <div class="mt-1.5 flex items-baseline gap-1.5">
            <span class="text-headline-md font-bold text-on-surface tnum">
              {{ tableMeta?.total ?? '—' }}
            </span>
            <span class="text-label-sm text-on-surface-variant">baris</span>
          </div>
          <p class="text-label-sm text-secondary mt-1">
            {{ resolvedDateRange.valid ? resolvedDateRange.label : 'Rentang tidak valid' }}
          </p>
        </AppCard>

        <AppCard v-for="card in summaryCards" :key="card.key">
          <span class="block text-label-sm font-semibold text-on-surface-variant uppercase tracking-wide truncate">
            {{ card.label }}
          </span>
          <div class="mt-1.5 flex items-baseline gap-1.5">
            <span class="text-headline-md font-bold text-on-surface tnum">{{ card.value }}</span>
            <span class="text-label-sm text-on-surface-variant">{{ card.unit }}</span>
          </div>
          <p class="text-label-sm text-on-surface-variant mt-1 tnum">{{ card.rangeText }}</p>
        </AppCard>
      </div>

      <!-- History Chart -->
      <HistoryChart
        :readings="chartReadings"
        :selected-metrics="selectedMetrics"
        :interval="chartIntervalUsed"
        :pond-name="activePond.name"
        :range-label="resolvedDateRange.valid ? resolvedDateRange.label : ''"
        :truncated="chartTruncated"
        :loading="chartLoading"
        :error="chartError"
        @retry="fetchHistoryAll"
      />

      <!-- Paginated Data Table & Mobile Cards -->
      <AppCard padding="p-0" class="overflow-hidden">
        <div class="p-4 md:p-5 border-b border-outline-variant/25 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
          <div>
            <h3 class="text-headline-sm font-bold text-on-surface">Tabel Data Sensor (Raw)</h3>
            <p class="text-label-sm text-on-surface-variant tnum">
              <template v-if="tableMeta">
                Menampilkan {{ tableRows.length }} dari {{ tableMeta.total }} catatan
              </template>
              <template v-else>Menunggu data...</template>
            </p>
          </div>

          <div class="flex items-center gap-2">
            <label for="hist-per-page" class="text-label-sm text-on-surface-variant">
              Baris/halaman:
            </label>
            <select
              id="hist-per-page"
              :value="tablePerPage"
              class="min-h-[44px] md:h-9 px-2.5 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-label-md text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
              @change="changePerPage($event.target.value)"
            >
              <option value="15">15</option>
              <option value="30">30</option>
              <option value="50">50</option>
            </select>
          </div>
        </div>

        <div v-if="tableLoading && !tableRows.length" class="p-5">
          <AppSkeleton :lines="6" height-class="h-10" />
        </div>

        <div v-else-if="tableError" class="p-5">
          <ErrorState
            title="Gagal memuat tabel riwayat"
            :message="tableError"
            @retry="fetchTableOnly"
          />
        </div>

        <div v-else-if="!tableRows.length" class="p-5">
          <EmptyState
            icon="table_rows"
            title="Tidak ada data sensor"
            description="Belum ada rekaman sensor untuk rentang tanggal dan filter yang dipilih."
          />
        </div>

        <template v-else>
          <!-- Desktop Table -->
          <div class="hidden md:block overflow-x-auto">
            <table class="w-full text-left border-collapse">
              <thead>
                <tr class="bg-surface-container-low text-label-sm text-on-surface-variant border-b border-outline-variant/30">
                  <th class="py-3 px-4 font-semibold whitespace-nowrap">Waktu (WIB)</th>
                  <th
                    v-for="sensor in selectedSensorDefs"
                    :key="sensor.key"
                    class="py-3 px-4 font-semibold whitespace-nowrap text-right"
                  >
                    {{ sensor.label }} ({{ sensor.unit }})
                  </th>
                </tr>
              </thead>
              <tbody class="divide-y divide-outline-variant/20 text-body-sm">
                <tr
                  v-for="(row, idx) in tableRows"
                  :key="`${row.recorded_at}-${idx}`"
                  class="hover:bg-surface-container-low/50 transition-colors"
                >
                  <td class="py-3 px-4 font-medium text-on-surface whitespace-nowrap tnum">
                    {{ formatWibDateTime(row.recorded_at) }}
                  </td>
                  <td
                    v-for="sensor in selectedSensorDefs"
                    :key="sensor.key"
                    class="py-3 px-4 text-right font-semibold text-on-surface whitespace-nowrap tnum"
                  >
                    {{ formatMetricValue(row[sensor.key], sensor.decimals) }}
                  </td>
                </tr>
              </tbody>
            </table>
          </div>

          <!-- Mobile Card List -->
          <div class="md:hidden divide-y divide-outline-variant/25">
            <div
              v-for="(row, idx) in tableRows"
              :key="`m-${row.recorded_at}-${idx}`"
              class="p-4 space-y-2.5"
            >
              <div class="flex items-center justify-between gap-2">
                <span class="text-label-md font-bold text-primary tnum">
                  {{ formatWibDateTime(row.recorded_at) }}
                </span>
              </div>

              <div class="grid grid-cols-2 gap-2">
                <div
                  v-for="sensor in selectedSensorDefs"
                  :key="sensor.key"
                  class="px-3 py-2 rounded-md bg-surface-container-low border border-outline-variant/20 flex items-center justify-between gap-2"
                >
                  <span class="text-label-sm text-on-surface-variant truncate">{{ sensor.label }}</span>
                  <span class="text-label-md font-bold text-on-surface tnum whitespace-nowrap">
                    {{ formatMetricValue(row[sensor.key], sensor.decimals) }} {{ sensor.unit }}
                  </span>
                </div>
              </div>
            </div>
          </div>

          <!-- Pagination Footer -->
          <div
            v-if="tableMeta && tableMeta.last_page > 1"
            class="p-4 border-t border-outline-variant/25 bg-surface-container-lowest flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-label-sm text-on-surface-variant"
          >
            <span class="tnum">
              Halaman <strong class="text-on-surface">{{ tableMeta.current_page }}</strong> dari
              <strong class="text-on-surface">{{ tableMeta.last_page }}</strong>
              ({{ tableMeta.total }} total baris)
            </span>
            <div class="flex items-center gap-2">
              <AppButton
                variant="secondary"
                size="sm"
                :disabled="tableMeta.current_page <= 1 || tableLoading"
                @click="goToPage(tableMeta.current_page - 1)"
              >
                <AppIcon name="chevron_left" :size="16" />
                <span>Sebelumnya</span>
              </AppButton>
              <AppButton
                variant="secondary"
                size="sm"
                :disabled="tableMeta.current_page >= tableMeta.last_page || tableLoading"
                @click="goToPage(tableMeta.current_page + 1)"
              >
                <span>Berikutnya</span>
                <AppIcon name="chevron_right" :size="16" />
              </AppButton>
            </div>
          </div>
        </template>
      </AppCard>
    </template>

    <AddPondModal
      :open="addPondOpen"
      @close="addPondOpen = false"
      @created="handlePondCreated"
    />
  </div>
</template>

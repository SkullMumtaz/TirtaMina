<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { alertsApi } from '@/api/alerts';
import { useAlertsStore } from '@/stores/alerts';
import { usePondStore } from '@/stores/pond';
import { usePolling } from '@/composables/usePolling';
import {
  formatRelativeTime,
  formatWibDateTime,
  formatWibDayGroup,
} from '@/composables/useFormat';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import AppSkeleton from '@/components/ui/AppSkeleton.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import ErrorState from '@/components/ui/ErrorState.vue';
import StatusChip from '@/components/ui/StatusChip.vue';

const router = useRouter();
const alertsStore = useAlertsStore();
const pondStore = usePondStore();

const SEVERITY_CHIPS = [
  { key: '', label: 'Semua', dotClass: '' },
  { key: 'danger', label: 'Bahaya', dotClass: 'bg-danger' },
  { key: 'warning', label: 'Waspada', dotClass: 'bg-warning' },
  { key: 'info', label: 'Info', dotClass: 'bg-primary-container' },
];

const ALERT_TYPE_LABELS = {
  threshold: 'Batas Parameter',
  offline: 'Perangkat Offline',
  sensor_fault: 'Gangguan Sensor',
  command_failed: 'Perintah Gagal',
  interlock: 'Interlock Aktif',
};

const METRIC_LABELS = {
  ph: { label: 'pH Air', unit: 'pH' },
  water_temp_c: { label: 'Suhu Air', unit: '°C' },
  water_level_cm: { label: 'Tinggi Air', unit: 'cm' },
  air_temp_c: { label: 'Suhu Udara', unit: '°C' },
  humidity_pct: { label: 'Kelembapan', unit: '% RH' },
  heater: { label: 'Heater', unit: '' },
  filter: { label: 'Filter Air', unit: '' },
  feeder: { label: 'Feeder', unit: '' },
};

const severityFilter = ref('');
const typeFilter = ref('');
const pondFilter = ref('');
const unreadOnly = ref(false);
const page = ref(1);

const alerts = ref([]);
const meta = ref(null);
const scopeUnreadCount = ref(0);
const loading = ref(false);
const error = ref('');
const refreshError = ref('');
const actionError = ref('');
const markingAll = ref(false);
const markingIds = ref(new Set());
const clearingOld = ref(false);
const deletingIds = ref(new Set());


let debounceTimer = null;
let fetchAbort = null;
let fetchSeq = 0;

const groupedAlerts = computed(() => {
  const groups = [];
  const byKey = new Map();

  for (const item of alerts.value) {
    const info = formatWibDayGroup(item.opened_at);
    let group = byKey.get(info.key);
    if (!group) {
      group = {
        key: info.key,
        label: info.label,
        dateLabel: info.dateLabel,
        items: [],
      };
      byKey.set(info.key, group);
      groups.push(group);
    }
    group.items.push(item);
  }

  return groups;
});

function clearDebounce() {
  if (debounceTimer !== null) {
    clearTimeout(debounceTimer);
    debounceTimer = null;
  }
}

function abortInFlight() {
  if (fetchAbort) {
    fetchAbort.abort();
    fetchAbort = null;
  }
}

function scheduleDebouncedFetch() {
  clearDebounce();
  debounceTimer = setTimeout(() => {
    fetchAlerts();
  }, 300);
}

function setSeverity(key) {
  severityFilter.value = key;
  page.value = 1;
  scheduleDebouncedFetch();
}

function toggleUnreadOnly() {
  unreadOnly.value = !unreadOnly.value;
  page.value = 1;
  scheduleDebouncedFetch();
}

function onPondFilterChange(val) {
  pondFilter.value = val;
  page.value = 1;
  scheduleDebouncedFetch();
}

function onTypeFilterChange(val) {
  typeFilter.value = val;
  page.value = 1;
  scheduleDebouncedFetch();
}

function goToPage(nextPage) {
  page.value = nextPage;
  clearDebounce();
  fetchAlerts();
}

async function syncTopBarUnread(signal) {
  if (!pondFilter.value) {
    alertsStore.setUnreadCount(scopeUnreadCount.value);
    return;
  }
  // If filtered to a single pond, also sync the global unread count for TopBar/Sidebar
  try {
    const globalRes = await alertsApi.list({ per_page: 1 }, { signal });
    if (typeof globalRes?.meta?.unread_count === 'number') {
      alertsStore.setUnreadCount(globalRes.meta.unread_count);
    }
  } catch {
    // ignore secondary sync failure
  }
}

async function fetchAlerts({ signal: externalSignal, silent = false } = {}) {
  clearDebounce();
  abortInFlight();

  const controller = new AbortController();
  fetchAbort = controller;
  const signal = controller.signal;
  const abortWithExternalSignal = () => controller.abort();
  if (externalSignal) {
    if (externalSignal.aborted) {
      controller.abort();
    } else {
      externalSignal.addEventListener('abort', abortWithExternalSignal, { once: true });
    }
  }
  const seq = ++fetchSeq;

  if (!silent) {
    loading.value = true;
    error.value = '';
    refreshError.value = '';
    actionError.value = '';
  }

  try {
    const params = {
      per_page: 20,
      page: page.value,
    };
    if (pondFilter.value) params.pond_id = pondFilter.value;
    if (severityFilter.value) params.severity = severityFilter.value;
    if (typeFilter.value) params.type = typeFilter.value;
    if (unreadOnly.value) params.unread = 1;

    const res = await alertsApi.list(params, { signal });
    if (seq !== fetchSeq) return;

    alerts.value = res.data || [];
    meta.value = res.meta || null;
    error.value = '';
    refreshError.value = '';

    if (typeof res.meta?.unread_count === 'number') {
      scopeUnreadCount.value = res.meta.unread_count;
      await syncTopBarUnread(signal);
    }
  } catch (err) {
    if (err?.name === 'AbortError' || seq !== fetchSeq) return;
    if (silent) {
      refreshError.value = 'Pembaruan otomatis gagal. Sistem akan mencoba kembali.';
      if (!alerts.value.length) {
        error.value = err?.message || 'Gagal memuat daftar notifikasi.';
      }
      throw err;
    }
    error.value = err?.message || 'Gagal memuat daftar notifikasi.';
  } finally {
    externalSignal?.removeEventListener('abort', abortWithExternalSignal);
    if (seq === fetchSeq) {
      loading.value = false;
      fetchAbort = null;
    }
  }
}

const alertsPolling = usePolling(
  (signal) => fetchAlerts({ signal, silent: true }),
  { intervalMs: 10000, maxBackoffMs: 60000 },
);

async function handleMarkRead(alert) {
  if (!alert || alert.is_read || markingIds.value.has(alert.id)) return;
  actionError.value = '';

  const nextSet = new Set(markingIds.value);
  nextSet.add(alert.id);
  markingIds.value = nextSet;

  try {
    await alertsApi.markRead(alert.id);
    alert.is_read = true;
    scopeUnreadCount.value = Math.max(0, scopeUnreadCount.value - 1);
    alertsStore.decrementUnread(1);

    if (unreadOnly.value) {
      alerts.value = alerts.value.filter((a) => a.id !== alert.id);
    }
  } catch (err) {
    actionError.value = err?.message || 'Gagal menandai notifikasi sebagai dibaca.';
  } finally {
    const cleaned = new Set(markingIds.value);
    cleaned.delete(alert.id);
    markingIds.value = cleaned;
  }
}

async function handleMarkAllRead() {
  if (markingAll.value || scopeUnreadCount.value === 0) return;
  markingAll.value = true;
  actionError.value = '';

  try {
    const targetPondId = pondFilter.value ? Number(pondFilter.value) : null;
    await alertsApi.markAllRead(targetPondId);
    alerts.value = alerts.value.map((a) => ({ ...a, is_read: true }));
    scopeUnreadCount.value = 0;

    if (!targetPondId) {
      alertsStore.setUnreadCount(0);
    } else {
      await syncTopBarUnread();
    }

    if (unreadOnly.value) {
      alerts.value = [];
    }
  } catch (err) {
    actionError.value = err?.message || 'Gagal menandai semua notifikasi sebagai dibaca.';
  } finally {
    markingAll.value = false;
  }
}

async function handleDeleteAlert(alert) {
  if (!alert || deletingIds.value.has(alert.id)) return;
  if (!window.confirm('Hapus notifikasi ini?')) return;

  actionError.value = '';
  const nextSet = new Set(deletingIds.value);
  nextSet.add(alert.id);
  deletingIds.value = nextSet;

  try {
    await alertsApi.remove(alert.id);
    alerts.value = alerts.value.filter((a) => a.id !== alert.id);

    if (meta.value && typeof meta.value.total === 'number') {
      meta.value.total = Math.max(0, meta.value.total - 1);
    }
    if (!alert.is_read) {
      scopeUnreadCount.value = Math.max(0, scopeUnreadCount.value - 1);
      alertsStore.decrementUnread(1);
    }
  } catch (err) {
    actionError.value = err?.message || 'Gagal menghapus notifikasi.';
  } finally {
    const cleaned = new Set(deletingIds.value);
    cleaned.delete(alert.id);
    deletingIds.value = cleaned;
  }
}

async function handleClearOld() {
  if (clearingOld.value) return;
  if (!window.confirm('Hapus semua notifikasi (termasuk yang belum dibaca)?')) {
    return;
  }

  clearingOld.value = true;
  actionError.value = '';

  try {
    const params = { days: 0 };
    if (pondFilter.value) params.pond_id = Number(pondFilter.value);

    await alertsApi.clearOld(params);
    page.value = 1;
    await fetchAlerts();
  } catch (err) {
    actionError.value = err?.message || 'Gagal membersihkan notifikasi.';
  } finally {
    clearingOld.value = false;
  }
}


function navigateToContext(alert, path) {
  if (alert?.pond_id) {
    pondStore.selectPond(alert.pond_id);
  }
  router.push(path);
}

function severityVisual(severity) {
  if (severity === 'danger') {
    return {
      border: 'border-l-4 border-l-danger',
      iconBg: 'bg-danger/10 text-danger',
      icon: 'error',
      chipLabel: 'Bahaya',
    };
  }
  if (severity === 'warning') {
    return {
      border: 'border-l-4 border-l-warning',
      iconBg: 'bg-warning/15 text-warning-text',
      icon: 'warning',
      chipLabel: 'Waspada',
    };
  }
  return {
    border: 'border-l-4 border-l-primary-container',
    iconBg: 'bg-surface-container text-primary',
    icon: 'info',
    chipLabel: 'Info',
  };
}

function formatMetricBadge(alert) {
  if (!alert.metric) return '';
  const info = METRIC_LABELS[alert.metric] || { label: alert.metric, unit: '' };
  if (alert.value === null || alert.value === undefined) return info.label;
  return `${info.label}: ${alert.value}${info.unit ? ` ${info.unit}` : ''}`;
}

onMounted(() => {
  fetchAlerts();
  alertsPolling.start(false);
});

onUnmounted(() => {
  clearDebounce();
  abortInFlight();
  alertsPolling.stop();
});
</script>

<template>
  <div class="space-y-5 md:space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div>
        <h2 class="text-headline-sm md:text-headline-md font-bold text-on-surface">
          Notifikasi &amp; Peringatan
        </h2>
        <p class="text-label-sm md:text-body-sm text-on-surface-variant mt-0.5">
          Peringatan kualitas air, perangkat offline, gangguan sensor, dan interlock sistem
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <AppButton
          variant="secondary"
          size="sm"
          :loading="clearingOld"
          :disabled="loading || !alerts.length"
          @click="handleClearOld"
        >
          <AppIcon name="delete_sweep" :size="16" />
          <span>Bersihkan Notifikasi</span>
        </AppButton>

        <AppButton
          variant="primary"
          size="sm"
          :loading="markingAll"
          :disabled="scopeUnreadCount === 0"
          @click="handleMarkAllRead"
        >
          <AppIcon name="done_all" :size="16" />
          <span>Tandai Semua Dibaca</span>
        </AppButton>
      </div>
    </div>

    <!-- Unread Summary Strip -->
    <AppCard padding="p-3.5 md:p-4">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3">
          <div
            class="w-9 h-9 rounded-md flex items-center justify-center shrink-0"
            :class="scopeUnreadCount > 0 ? 'bg-primary-container text-on-primary' : 'bg-secondary-container text-nominal'"
          >
            <AppIcon
              :name="scopeUnreadCount > 0 ? 'notifications_active' : 'check_circle'"
              :size="20"
            />
          </div>
          <div>
            <p class="text-label-lg font-bold text-on-surface tnum">
              <template v-if="scopeUnreadCount > 0">
                {{ scopeUnreadCount }} notifikasi belum dibaca
              </template>
              <template v-else>Semua notifikasi telah dibaca</template>
            </p>
            <p class="text-label-sm text-on-surface-variant tnum">
              Total sesuai filter: {{ meta?.total ?? alerts.length }} peringatan
            </p>
          </div>
        </div>

        <button
          type="button"
          :aria-pressed="unreadOnly"
          class="min-h-[44px] md:min-h-[36px] inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full border text-label-md transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
          :class="
            unreadOnly
              ? 'bg-primary-container text-on-primary border-primary-container font-semibold'
              : 'bg-surface-container-low text-on-surface-variant border-outline-variant/40 hover:text-on-surface'
          "
          @click="toggleUnreadOnly"
        >
          <span
            class="w-2 h-2 rounded-full"
            :class="unreadOnly ? 'bg-on-primary' : 'bg-danger'"
          />
          <span>Hanya Belum Dibaca</span>
        </button>
      </div>
    </AppCard>

    <!-- Filter Controls -->
    <AppCard class="space-y-3.5">
      <div class="flex flex-wrap items-center gap-2" role="group" aria-label="Filter tingkat peringatan">
        <button
          v-for="chip in SEVERITY_CHIPS"
          :key="chip.key || 'all'"
          type="button"
          :aria-pressed="severityFilter === chip.key"
          class="min-h-[44px] md:min-h-[36px] inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full border text-label-md transition-all focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
          :class="
            severityFilter === chip.key
              ? 'bg-primary-container text-on-primary border-primary-container font-semibold shadow-soft'
              : 'bg-surface-container-lowest text-on-surface-variant border-outline-variant/50 hover:bg-surface-container-low hover:text-on-surface'
          "
          @click="setSeverity(chip.key)"
        >
          <span
            v-if="chip.dotClass"
            class="w-2 h-2 rounded-full shrink-0"
            :class="severityFilter === chip.key ? 'bg-on-primary' : chip.dotClass"
          />
          <span>{{ chip.label }}</span>
        </button>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-outline-variant/25">
        <div>
          <label for="notif-pond" class="block text-label-sm text-on-surface-variant mb-1">
            Filter Kolam
          </label>
          <select
            id="notif-pond"
            :value="pondFilter"
            class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
            @change="onPondFilterChange($event.target.value)"
          >
            <option value="">Semua Kolam</option>
            <option v-for="pond in pondStore.ponds" :key="pond.id" :value="String(pond.id)">
              {{ pond.name }}
            </option>
          </select>
        </div>

        <div>
          <label for="notif-type" class="block text-label-sm text-on-surface-variant mb-1">
            Jenis Peringatan
          </label>
          <select
            id="notif-type"
            :value="typeFilter"
            class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
            @change="onTypeFilterChange($event.target.value)"
          >
            <option value="">Semua Jenis</option>
            <option value="threshold">Batas Parameter</option>
            <option value="offline">Perangkat Offline</option>
            <option value="sensor_fault">Gangguan Sensor</option>
            <option value="command_failed">Perintah Gagal</option>
            <option value="interlock">Interlock Aktif</option>
          </select>
        </div>
      </div>
    </AppCard>

    <p v-if="refreshError" class="text-label-sm text-on-surface-variant">{{ refreshError }}</p>
    <p v-if="actionError" class="text-body-sm text-danger font-medium">{{ actionError }}</p>

    <!-- Loading -->
    <div v-if="loading && !alerts.length" class="space-y-3">
      <AppCard v-for="n in 3" :key="n">
        <AppSkeleton :lines="3" height-class="h-6" />
      </AppCard>
    </div>

    <!-- Error -->
    <ErrorState
      v-else-if="error"
      title="Gagal memuat notifikasi"
      :message="error"
      @retry="fetchAlerts"
    />

    <!-- Empty -->
    <EmptyState
      v-else-if="!alerts.length"
      icon="notifications"
      title="Tidak ada notifikasi"
      description="Belum ada peringatan sistem yang sesuai dengan filter saat ini."
    />

    <!-- Day-Grouped Alert Cards -->
    <div v-else class="space-y-6">
      <section v-for="group in groupedAlerts" :key="group.key" class="space-y-3">
        <div class="flex items-center justify-between px-1">
          <div class="flex items-baseline gap-2">
            <h3 class="text-label-lg font-bold text-on-surface">{{ group.label }}</h3>
            <span v-if="group.dateLabel" class="text-label-sm text-on-surface-variant">
              {{ group.dateLabel }}
            </span>
          </div>
          <span class="px-2.5 py-0.5 rounded-full bg-surface-container text-primary text-label-sm font-semibold tnum">
            {{ group.items.length }} Notifikasi
          </span>
        </div>

        <div class="space-y-3">
          <article
            v-for="alert in group.items"
            :key="alert.id"
            class="bg-surface-container-lowest rounded-lg border border-secondary-fixed-dim/25 shadow-soft p-4 md:p-5 transition-opacity"
            :class="[severityVisual(alert.severity).border, alert.is_read ? 'opacity-80' : '']"
          >
            <div class="flex flex-col md:flex-row md:items-start justify-between gap-3">
              <div class="flex items-start gap-3 min-w-0">
                <div
                  class="w-10 h-10 rounded-md flex items-center justify-center shrink-0 mt-0.5"
                  :class="severityVisual(alert.severity).iconBg"
                >
                  <AppIcon :name="severityVisual(alert.severity).icon" :size="20" />
                </div>

                <div class="min-w-0 space-y-1.5">
                  <div class="flex flex-wrap items-center gap-2">
                    <StatusChip
                      :status="alert.severity"
                      :label="severityVisual(alert.severity).chipLabel"
                    />
                    <span class="px-2.5 py-0.5 rounded-full bg-surface-container-low text-on-surface-variant text-label-sm font-semibold">
                      {{ ALERT_TYPE_LABELS[alert.type] || alert.type }}
                    </span>
                    <span
                      v-if="!alert.is_read"
                      class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-primary-fixed text-primary text-label-sm font-bold"
                    >
                      <span class="w-1.5 h-1.5 rounded-full bg-primary" />
                      Belum Dibaca
                    </span>
                    <span
                      v-if="alert.resolved_at"
                      class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-secondary-container text-on-surface text-label-sm font-semibold"
                    >
                      Pulih
                    </span>
                  </div>

                  <p class="text-body-md font-semibold text-on-surface leading-snug">
                    {{ alert.message }}
                  </p>

                  <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-label-sm text-on-surface-variant tnum">
                    <span v-if="alert.pond_name" class="font-semibold text-on-surface">
                      {{ alert.pond_name }}
                    </span>
                    <span v-if="alert.metric" class="font-medium text-primary">
                      {{ formatMetricBadge(alert) }}
                    </span>
                    <span>
                      {{ formatWibDateTime(alert.opened_at) }} ({{ formatRelativeTime(alert.opened_at) }})
                    </span>
                  </div>
                </div>
              </div>

              <div class="flex flex-wrap md:flex-col items-center md:items-end justify-end gap-2 shrink-0 pt-2 md:pt-0 border-t md:border-t-0 border-outline-variant/20">
                <button
                  v-if="!alert.is_read"
                  type="button"
                  :disabled="markingIds.has(alert.id)"
                  class="min-h-[44px] md:min-h-[36px] inline-flex items-center gap-1.5 px-3 py-1.5 rounded bg-surface-container text-primary hover:bg-surface-container-high text-label-md font-semibold transition-colors disabled:opacity-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
                  @click="handleMarkRead(alert)"
                >
                  <AppIcon name="done" :size="16" />
                  <span>Tandai Dibaca</span>
                </button>
                <span
                  v-else
                  class="inline-flex items-center gap-1 text-label-sm text-on-surface-variant py-1"
                >
                  <AppIcon name="done_all" :size="15" />
                  <span>Sudah dibaca</span>
                </span>

                <button
                  v-if="alert.type === 'interlock' || alert.type === 'command_failed'"
                  type="button"
                  class="min-h-[44px] md:min-h-[36px] inline-flex items-center gap-1 text-label-sm font-semibold text-primary hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-primary rounded px-1"
                  @click="navigateToContext(alert, '/kontrol')"
                >
                  <span>Periksa Kontrol</span>
                  <AppIcon name="chevron_right" :size="15" />
                </button>
                <button
                  v-else
                  type="button"
                  class="min-h-[44px] md:min-h-[36px] inline-flex items-center gap-1 text-label-sm font-semibold text-secondary hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-primary rounded px-1"
                  @click="navigateToContext(alert, '/')"
                >
                  <span>Lihat Dashboard</span>
                  <AppIcon name="chevron_right" :size="15" />
                </button>

                <button
                  type="button"
                  :disabled="deletingIds.has(alert.id)"
                  class="min-h-[44px] md:min-h-[36px] inline-flex items-center gap-1 text-label-sm font-semibold text-danger hover:underline disabled:opacity-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-danger rounded px-1"
                  @click="handleDeleteAlert(alert)"
                >
                  <AppIcon name="delete" :size="15" />
                  <span>Hapus</span>
                </button>
              </div>
            </div>
          </article>
        </div>
      </section>


      <!-- Pagination -->
      <AppCard
        v-if="meta && meta.last_page > 1"
        padding="p-4"
        class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 text-label-sm text-on-surface-variant"
      >
        <span class="tnum">
          Halaman <strong class="text-on-surface">{{ meta.current_page }}</strong> dari
          <strong class="text-on-surface">{{ meta.last_page }}</strong>
          ({{ meta.total }} notifikasi)
        </span>
        <div class="flex items-center gap-2">
          <AppButton
            variant="secondary"
            size="sm"
            :disabled="meta.current_page <= 1 || loading"
            @click="goToPage(meta.current_page - 1)"
          >
            <AppIcon name="chevron_left" :size="16" />
            <span>Sebelumnya</span>
          </AppButton>
          <AppButton
            variant="secondary"
            size="sm"
            :disabled="meta.current_page >= meta.last_page || loading"
            @click="goToPage(meta.current_page + 1)"
          >
            <span>Berikutnya</span>
            <AppIcon name="chevron_right" :size="16" />
          </AppButton>
        </div>
      </AppCard>
    </div>
  </div>
</template>

import { computed, ref, watch } from 'vue';
import { controlApi } from '@/api/control';
import { usePondStore } from '@/stores/pond';
import { usePolling } from '@/composables/usePolling';
import { useCommandRunner } from '@/composables/useCommandRunner';

export function usePondControlWorkspace() {
  const pondStore = usePondStore();
  const commandRunner = useCommandRunner();

  const latestError = ref('');

  const schedules = ref([]);
  const schedulesLoading = ref(false);
  const schedulesError = ref('');

  const activityLogs = ref([]);
  const activityMeta = ref(null);
  const activityFilters = ref({ actuator: '', source: '', page: 1 });
  const activityLoading = ref(false);
  const activityError = ref('');

  const feedLogs = ref([]);
  const feedLogsMeta = ref(null);
  const feedLogsFilters = ref({ source: '', result: '', page: 1 });
  const feedLogsLoading = ref(false);
  const feedLogsError = ref('');
  const recentOkFeeds = ref([]);

  const activePondId = computed(() => pondStore.selectedPond?.id || null);

  const latest = computed(() =>
    pondStore.latest?.pond?.id === activePondId.value ? pondStore.latest : null,
  );

  const activePond = computed(() => latest.value?.pond || pondStore.selectedPond || null);
  const reading = computed(() => latest.value?.reading || null);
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
  const statuses = computed(() => latest.value?.statuses || {});
  const device = computed(() => latest.value?.device ?? activePond.value?.device ?? null);

  const isInitialLoading = computed(
    () =>
      (pondStore.loadingPonds && !pondStore.ponds.length) ||
      (Boolean(activePondId.value) && !latest.value && !latestError.value),
  );

  const isDeviceOffline = computed(() => Boolean(device.value && !device.value.is_online));

  const levelCritMin = computed(() => {
    const val = thresholds.value?.water_level_cm?.crit_min;
    return val !== null && val !== undefined ? Number(val) : null;
  });

  const tempCritMax = computed(() => {
    const val = thresholds.value?.water_temp_c?.crit_max;
    return val !== null && val !== undefined ? Number(val) : null;
  });

  const heaterInterlockReason = computed(() => {
    if (!reading.value) {
      return 'Data sensor belum tersedia — heater tidak dapat dinyalakan hingga tinggi & suhu air terbaca.';
    }
    if (reading.value.water_level_cm === null || reading.value.water_level_cm === undefined) {
      return 'Interlock aktif: tinggi air tidak diketahui.';
    }
    if (levelCritMin.value !== null && Number(reading.value.water_level_cm) < levelCritMin.value) {
      return `Interlock aktif: tinggi air (${reading.value.water_level_cm} cm) di bawah batas kritis (${levelCritMin.value} cm).`;
    }
    if (reading.value.water_temp_c === null || reading.value.water_temp_c === undefined) {
      return 'Interlock aktif: data suhu air tidak tersedia.';
    }
    if (tempCritMax.value !== null && Number(reading.value.water_temp_c) >= tempCritMax.value) {
      return `Interlock aktif: suhu air (${reading.value.water_temp_c}°C) mencapai batas kritis atas (${tempCritMax.value}°C).`;
    }
    return '';
  });

  const filterInterlockReason = computed(() => {
    if (!reading.value) {
      return 'Data tinggi air belum tersedia — pompa filter tidak dapat dinyalakan.';
    }
    if (reading.value.water_level_cm === null || reading.value.water_level_cm === undefined) {
      return 'Interlock aktif: tinggi air tidak diketahui.';
    }
    if (levelCritMin.value !== null && Number(reading.value.water_level_cm) < levelCritMin.value) {
      return `Interlock aktif: tinggi air (${reading.value.water_level_cm} cm) di bawah batas kritis (${levelCritMin.value} cm).`;
    }
    return '';
  });

  async function fetchSchedules(pondId = activePondId.value, signal) {
    if (!pondId) return;
    if (!schedules.value.length) schedulesLoading.value = true;
    schedulesError.value = '';
    try {
      const res = await controlApi.listFeedSchedules(pondId, { signal });
      if (activePondId.value !== pondId) return;
      schedules.value = res.data || [];
    } catch (err) {
      if (err?.name === 'AbortError' || activePondId.value !== pondId) return;
      schedulesError.value = err?.message || 'Gagal memuat jadwal pakan.';
    } finally {
      schedulesLoading.value = false;
    }
  }

  async function fetchActivity(pondId = activePondId.value, signal) {
    if (!pondId) return;
    if (!activityLogs.value.length) activityLoading.value = true;
    activityError.value = '';
    try {
      const params = {
        per_page: 15,
        page: activityFilters.value.page,
      };
      if (activityFilters.value.actuator) params.actuator = activityFilters.value.actuator;
      if (activityFilters.value.source) params.source = activityFilters.value.source;

      const res = await controlApi.getActivity(pondId, params, { signal });
      if (activePondId.value !== pondId) return;
      activityLogs.value = res.data || [];
      activityMeta.value = res.meta || null;
    } catch (err) {
      if (err?.name === 'AbortError' || activePondId.value !== pondId) return;
      activityError.value = err?.message || 'Gagal memuat log aktivitas aktuator.';
    } finally {
      activityLoading.value = false;
    }
  }

  async function fetchFeedLogs(pondId = activePondId.value, signal) {
    if (!pondId) return;
    if (!feedLogs.value.length) feedLogsLoading.value = true;
    feedLogsError.value = '';
    try {
      const params = {
        per_page: 15,
        page: feedLogsFilters.value.page,
      };
      if (feedLogsFilters.value.source) params.source = feedLogsFilters.value.source;
      if (feedLogsFilters.value.result) params.result = feedLogsFilters.value.result;

      const res = await controlApi.getFeedLogs(pondId, params, { signal });
      if (activePondId.value !== pondId) return;
      feedLogs.value = res.data || [];
      feedLogsMeta.value = res.meta || null;

      if (!params.source && !params.result && params.page === 1) {
        recentOkFeeds.value = (res.data || []).filter((item) => item.result === 'ok');
      } else {
        const okRes = await controlApi.getFeedLogs(pondId, { result: 'ok', per_page: 20 }, { signal });
        if (activePondId.value === pondId) {
          recentOkFeeds.value = okRes.data || [];
        }
      }
    } catch (err) {
      if (err?.name === 'AbortError' || activePondId.value !== pondId) return;
      feedLogsError.value = err?.message || 'Gagal memuat log pemberian pakan.';
    } finally {
      feedLogsLoading.value = false;
    }
  }

  async function refreshAllAfterAction() {
    const pondId = activePondId.value;
    if (!pondId) return;
    await Promise.allSettled([
      pondStore.fetchLatest(pondId),
      fetchSchedules(pondId),
      fetchActivity(pondId),
      fetchFeedLogs(pondId),
    ]);
  }

  async function pollWorkspace(signal) {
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
          latestError.value = err?.message || 'Gagal memuat status kolam.';
        }
        throw err;
      });

    await Promise.allSettled([
      latestPromise,
      fetchSchedules(pondId, signal),
      fetchActivity(pondId, signal),
      fetchFeedLogs(pondId, signal),
    ]);

    await latestPromise;
  }

  const polling = usePolling(pollWorkspace, { intervalMs: 10000, maxBackoffMs: 60000 });

  watch(
    activePondId,
    (newId, oldId) => {
      if (!newId) {
        polling.stop();
        return;
      }
      if (newId !== oldId) {
        commandRunner.clearForPond(newId);
        latestError.value = '';
        schedules.value = [];
        schedulesError.value = '';
        activityLogs.value = [];
        activityMeta.value = null;
        activityError.value = '';
        activityFilters.value = { actuator: '', source: '', page: 1 };
        feedLogs.value = [];
        feedLogsMeta.value = null;
        feedLogsError.value = '';
        feedLogsFilters.value = { source: '', result: '', page: 1 };
        recentOkFeeds.value = [];
        polling.start(true);
      }
    },
    { immediate: true },
  );

  function setActivityFilters(patch) {
    activityFilters.value = { ...activityFilters.value, ...patch };
    fetchActivity();
  }

  function setFeedLogsFilters(patch) {
    feedLogsFilters.value = { ...feedLogsFilters.value, ...patch };
    fetchFeedLogs();
  }

  return {
    pondStore,
    commandRunner,
    polling,
    activePondId,
    latest,
    latestError,
    activePond,
    reading,
    thresholds,
    actuators,
    statuses,
    device,
    isInitialLoading,
    isDeviceOffline,
    levelCritMin,
    tempCritMax,
    heaterInterlockReason,
    filterInterlockReason,
    schedules,
    schedulesLoading,
    schedulesError,
    activityLogs,
    activityMeta,
    activityFilters,
    activityLoading,
    activityError,
    feedLogs,
    feedLogsMeta,
    feedLogsFilters,
    feedLogsLoading,
    feedLogsError,
    recentOkFeeds,
    fetchSchedules,
    fetchActivity,
    fetchFeedLogs,
    setActivityFilters,
    setFeedLogsFilters,
    refreshAllAfterAction,
  };
}

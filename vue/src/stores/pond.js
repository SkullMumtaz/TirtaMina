import { computed, ref } from 'vue';
import { defineStore } from 'pinia';
import { pondsApi } from '@/api/ponds';
import { useAlertsStore } from './alerts';

const POND_STORAGE_KEY = 'tm_pond_id';

function readSavedPondId() {
  try {
    const raw = localStorage.getItem(POND_STORAGE_KEY);
    return raw ? Number(raw) : null;
  } catch {
    return null;
  }
}

function writeSavedPondId(id) {
  try {
    if (id) {
      localStorage.setItem(POND_STORAGE_KEY, String(id));
    } else {
      localStorage.removeItem(POND_STORAGE_KEY);
    }
  } catch {
    // ignore storage errors
  }
}

export const usePondStore = defineStore('pond', () => {
  const ponds = ref([]);
  const selectedPondId = ref(readSavedPondId());
  const latest = ref(null);
  const loadingPonds = ref(false);
  const loadingLatest = ref(false);
  const error = ref(null);

  const selectedPond = computed(() => {
    if (!ponds.value.length) return null;
    return ponds.value.find((p) => p.id === selectedPondId.value) || ponds.value[0];
  });

  function selectPond(id) {
    const numId = Number(id);
    selectedPondId.value = numId;
    writeSavedPondId(numId);
  }

  async function fetchPonds() {
    loadingPonds.value = true;
    error.value = null;
    try {
      const res = await pondsApi.list();
      ponds.value = res.data || [];
      if (ponds.value.length) {
        const exists = ponds.value.some((p) => p.id === selectedPondId.value);
        if (!exists) {
          selectPond(ponds.value[0].id);
        }
      } else {
        selectedPondId.value = null;
        latest.value = null;
        writeSavedPondId(null);
      }
      return ponds.value;
    } catch (err) {
      error.value = err.message || 'Gagal memuat daftar kolam.';
      throw err;
    } finally {
      loadingPonds.value = false;
    }
  }

  async function fetchLatest(pondId = selectedPond.value?.id, options = {}) {
    if (!pondId) return null;
    loadingLatest.value = true;
    try {
      const data = await pondsApi.getLatest(pondId, options);
      if (selectedPond.value?.id === pondId || !selectedPond.value) {
        latest.value = data;
        const alertsStore = useAlertsStore();
        if (typeof data.unread_alerts_count === 'number') {
          alertsStore.setUnreadCount(data.unread_alerts_count);
        }
      }
      return data;
    } finally {
      loadingLatest.value = false;
    }
  }

  function updatePondData(updatedPond) {
    if (!updatedPond?.id) return;
    const idx = ponds.value.findIndex((p) => p.id === updatedPond.id);
    if (idx !== -1) {
      ponds.value[idx] = { ...ponds.value[idx], ...updatedPond };
    }
    if (latest.value?.pond?.id === updatedPond.id) {
      latest.value = {
        ...latest.value,
        pond: { ...latest.value.pond, ...updatedPond },
      };
    }
  }

  async function deletePond(pondId) {
    const numId = Number(pondId);
    await pondsApi.remove(numId);

    ponds.value = ponds.value.filter((p) => p.id !== numId);
    if (latest.value?.pond?.id === numId) {
      latest.value = null;
    }

    if (ponds.value.length) {
      if (selectedPondId.value === numId || !ponds.value.some((p) => p.id === selectedPondId.value)) {
        selectPond(ponds.value[0].id);
      }
    } else {
      selectedPondId.value = null;
      latest.value = null;
      writeSavedPondId(null);
    }
  }

  function reset() {
    ponds.value = [];
    selectedPondId.value = null;
    latest.value = null;
    loadingPonds.value = false;
    loadingLatest.value = false;
    error.value = null;
    writeSavedPondId(null);
  }

  return {
    ponds,
    selectedPondId,
    selectedPond,
    latest,
    loadingPonds,
    loadingLatest,
    error,
    selectPond,
    fetchPonds,
    fetchLatest,
    updatePondData,
    deletePond,
    reset,
  };
});

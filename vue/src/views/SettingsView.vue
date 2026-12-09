<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { devicesApi, speciesApi, usersApi } from '@/api/settings';
import { useAuthStore } from '@/stores/auth';
import { usePondStore } from '@/stores/pond';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import ErrorState from '@/components/ui/ErrorState.vue';
import StatusChip from '@/components/ui/StatusChip.vue';
import PondSettingsSection from '@/components/settings/PondSettingsSection.vue';
import SpeciesThresholdsSection from '@/components/settings/SpeciesThresholdsSection.vue';
import DevicesSection from '@/components/settings/DevicesSection.vue';
import UsersSection from '@/components/settings/UsersSection.vue';
import AddPondModal from '@/components/pond/AddPondModal.vue';

const router = useRouter();
const auth = useAuthStore();
const pondStore = usePondStore();

const activeTab = ref('all'); // 'all' | 'pond' | 'species' | 'devices' | 'users'
const loggingOut = ref(false);
const addPondOpen = ref(false);

const speciesList = ref([]);
const speciesLoading = ref(false);
const speciesError = ref('');

const adminDevices = ref([]);
const devicesLoading = ref(false);
const devicesError = ref('');

const usersList = ref([]);
const usersLoading = ref(false);
const usersError = ref('');

let abortController = null;

const tabs = computed(() => {
  const base = [
    { key: 'all', label: 'Semua' },
    { key: 'pond', label: 'Kolam' },
    { key: 'species', label: 'Ambang Spesies' },
    { key: 'devices', label: 'Perangkat IoT' },
  ];
  if (auth.isAdmin) {
    base.push({ key: 'users', label: 'Pengguna' });
  }
  return base;
});

const visibleDevices = computed(() => {
  if (auth.isAdmin) {
    const pondByDeviceId = new Map(
      pondStore.ponds.filter((p) => p.device_id).map((p) => [p.device_id, p.name]),
    );
    return adminDevices.value.map((d) => ({
      ...d,
      pond_name: pondByDeviceId.get(d.id) || '',
    }));
  }

  return pondStore.ponds
    .filter((p) => p.device)
    .map((p) => ({
      ...p.device,
      pond_name: p.name,
    }));
});

function showSection(key) {
  return activeTab.value === 'all' || activeTab.value === key;
}

async function fetchSpecies(signal) {
  speciesLoading.value = true;
  speciesError.value = '';
  try {
    const res = await speciesApi.list({ signal });
    speciesList.value = res.data || [];
  } catch (err) {
    if (err?.name === 'AbortError') return;
    speciesError.value = err?.message || 'Gagal memuat daftar spesies.';
  } finally {
    speciesLoading.value = false;
  }
}

async function fetchDevices(signal) {
  if (!auth.isAdmin) return;
  devicesLoading.value = true;
  devicesError.value = '';
  try {
    const res = await devicesApi.list({ signal });
    adminDevices.value = res.data || [];
  } catch (err) {
    if (err?.name === 'AbortError') return;
    devicesError.value = err?.message || 'Gagal memuat daftar perangkat.';
  } finally {
    devicesLoading.value = false;
  }
}

async function fetchUsers(signal) {
  if (!auth.isAdmin) return;
  usersLoading.value = true;
  usersError.value = '';
  try {
    const res = await usersApi.list({ signal });
    usersList.value = res.data || [];
  } catch (err) {
    if (err?.name === 'AbortError') return;
    usersError.value = err?.message || 'Gagal memuat daftar pengguna.';
  } finally {
    usersLoading.value = false;
  }
}

async function loadAll() {
  if (abortController) abortController.abort();
  abortController = new AbortController();
  const signal = abortController.signal;

  const tasks = [fetchSpecies(signal)];
  if (!pondStore.ponds.length && !pondStore.loadingPonds) {
    tasks.push(pondStore.fetchPonds());
  }
  if (auth.isAdmin) {
    tasks.push(fetchDevices(signal), fetchUsers(signal));
  }
  await Promise.allSettled(tasks);
}

function handlePondUpdated(updatedPond) {
  if (updatedPond) {
    pondStore.updatePondData(updatedPond);
  } else {
    pondStore.fetchPonds().catch(() => {});
  }
}

async function handlePondCreated(payload) {
  if (auth.isAdmin) {
    await fetchDevices();
  }
  if (payload?.isFirstPond) {
    router.push('/');
  }
}

async function handleSpeciesUpdated() {
  await Promise.allSettled([fetchSpecies(), pondStore.fetchPonds()]);
}

async function handleLogout() {
  if (loggingOut.value) return;
  loggingOut.value = true;
  try {
    await auth.logout();
    router.push('/login');
  } finally {
    loggingOut.value = false;
  }
}

onMounted(() => {
  loadAll();
});

onUnmounted(() => {
  if (abortController) abortController.abort();
});
</script>

<template>
  <div class="space-y-5 md:space-y-6">
    <!-- Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div>
        <h2 class="text-headline-sm md:text-headline-md font-bold text-on-surface">
          Pengaturan &amp; Konfigurasi
        </h2>
        <p class="text-label-sm md:text-body-sm text-on-surface-variant mt-0.5">
          Akun pengguna, pengaturan kolam, ambang batas spesies, dan perangkat ESP32
        </p>
      </div>

      <AppButton variant="secondary" size="sm" @click="loadAll">
        <AppIcon name="refresh" :size="16" />
        <span>Segarkan</span>
      </AppButton>
    </div>

    <!-- User Profile & Logout Card -->
    <AppCard>
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div class="flex items-start sm:items-center gap-3.5 min-w-0">
          <div class="w-12 h-12 rounded-lg bg-primary-container text-on-primary flex items-center justify-center shrink-0">
            <AppIcon name="account_circle" :size="28" />
          </div>
          <div class="min-w-0 space-y-1">
            <div class="flex flex-wrap items-center gap-2">
              <h3 class="text-headline-sm font-bold text-on-surface truncate">
                {{ auth.user?.name || 'Pengguna' }}
              </h3>
              <StatusChip
                :status="auth.isAdmin ? 'info' : 'normal'"
                :label="auth.isAdmin ? 'Admin' : auth.user?.role === 'user' ? 'Pengguna' : 'Operator'"
                :dot="false"
              />
            </div>
            <p class="text-body-sm text-on-surface-variant truncate">
              {{ auth.user?.email || '—' }}
            </p>
            <p class="text-label-sm text-on-surface-variant">
              Akses kolam:
              <strong class="text-on-surface">
                {{
                  pondStore.ponds.length
                    ? pondStore.ponds.map((p) => p.name).join(', ')
                    : 'Belum ada kolam'
                }}
              </strong>
            </p>
          </div>
        </div>

        <AppButton
          variant="danger"
          :loading="loggingOut"
          class="self-start sm:self-center shrink-0"
          @click="handleLogout"
        >
          <AppIcon name="logout" :size="18" />
          <span>Keluar dari Akun</span>
        </AppButton>
      </div>
    </AppCard>

    <!-- Section Tabs -->
    <div class="flex items-center gap-2 overflow-x-auto pb-1" role="tablist" aria-label="Bagian pengaturan">
      <button
        v-for="tab in tabs"
        :key="tab.key"
        type="button"
        role="tab"
        :aria-selected="activeTab === tab.key"
        class="min-h-[44px] md:min-h-[38px] px-4 py-2 rounded-full text-label-md whitespace-nowrap border transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
        :class="
          activeTab === tab.key
            ? 'bg-primary-container text-on-primary border-primary-container font-semibold shadow-soft'
            : 'bg-surface-container-lowest text-on-surface-variant border-outline-variant/50 hover:bg-surface-container-low hover:text-on-surface'
        "
        @click="activeTab = tab.key"
      >
        {{ tab.label }}
      </button>
    </div>

    <ErrorState
      v-if="pondStore.error && !pondStore.ponds.length && !pondStore.loadingPonds"
      title="Gagal memuat daftar kolam"
      :message="pondStore.error"
      @retry="pondStore.fetchPonds"
    />

    <!-- Pond Settings -->
    <PondSettingsSection
      v-else-if="showSection('pond')"
      :pond="pondStore.selectedPond"
      :ponds="pondStore.ponds"
      :species-list="speciesList"
      :is-admin="auth.isAdmin"
      @select-pond="pondStore.selectPond"
      @updated="handlePondUpdated"
      @add-pond="addPondOpen = true"
    />

    <!-- Species Profile & Thresholds -->
    <SpeciesThresholdsSection
      v-if="showSection('species')"
      :species-list="speciesList"
      :loading="speciesLoading"
      :error="speciesError"
      :is-admin="auth.isAdmin"
      @retry="fetchSpecies()"
      @updated="handleSpeciesUpdated"
    />

    <!-- Device List & Admin Token Actions -->
    <DevicesSection
      v-if="showSection('devices')"
      :devices="visibleDevices"
      :loading="devicesLoading"
      :error="devicesError"
      :is-admin="auth.isAdmin"
      @retry="fetchDevices()"
      @changed="fetchDevices(); pondStore.fetchPonds()"
    />

    <!-- Admin-only User Management -->
    <UsersSection
      v-if="auth.isAdmin && showSection('users')"
      :users="usersList"
      :ponds="pondStore.ponds"
      :current-user-id="auth.user?.id || null"
      :loading="usersLoading"
      :error="usersError"
      @retry="fetchUsers()"
      @changed="fetchUsers()"
    />

    <AddPondModal
      :open="addPondOpen"
      :species-list="speciesList"
      @close="addPondOpen = false"
      @created="handlePondCreated"
    />
  </div>
</template>

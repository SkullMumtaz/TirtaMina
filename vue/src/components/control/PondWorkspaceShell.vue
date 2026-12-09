<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { formatWibDateTime } from '@/composables/useFormat';
import AppButton from '@/components/ui/AppButton.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import AppSkeleton from '@/components/ui/AppSkeleton.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import ErrorState from '@/components/ui/ErrorState.vue';
import StatusChip from '@/components/ui/StatusChip.vue';
import AddPondModal from '@/components/pond/AddPondModal.vue';
import TelemetrySnapshotBar from './TelemetrySnapshotBar.vue';
import CommandStatusBanner from './CommandStatusBanner.vue';

defineProps({
  workspace: { type: Object, required: true },
  title: { type: String, required: true },
  subtitle: { type: String, default: '' },
});

const router = useRouter();
const addPondOpen = ref(false);

function handlePondCreated(payload) {
  if (payload?.isFirstPond) {
    router.push('/');
  }
}

function retryLoad(ws) {
  ws.latestError.value = '';
  ws.polling.refresh();
}
</script>

<template>
  <div class="space-y-5 md:space-y-6 min-w-0">
    <!-- Top pond load error -->
    <ErrorState
      v-if="workspace.pondStore.error && !workspace.pondStore.ponds.length && !workspace.pondStore.loadingPonds"
      title="Gagal memuat daftar kolam"
      :message="workspace.pondStore.error"
      @retry="workspace.pondStore.fetchPonds"
    />

    <!-- Empty pond state -->
    <EmptyState
      v-else-if="!workspace.pondStore.loadingPonds && !workspace.pondStore.ponds.length"
      icon="water"
      title="Belum ada kolam"
      description="Tambahkan kolam pertama Anda untuk mulai mengatur aktuator dan jadwal pakan otomatis."
    >
      <template #action>
        <AppButton variant="primary" @click="addPondOpen = true">
          <AppIcon name="add" :size="18" />
          <span>Tambah Kolam</span>
        </AppButton>
      </template>
    </EmptyState>

    <!-- Initial loading skeleton -->
    <template v-else-if="workspace.isInitialLoading.value">
      <div class="space-y-4">
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
          <div
            v-for="n in 3"
            :key="n"
            class="bg-surface-container-lowest rounded-lg p-4 border border-secondary-fixed-dim/25 shadow-soft"
          >
            <AppSkeleton :lines="2" height-class="h-5" />
          </div>
        </div>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
          <div
            v-for="n in 2"
            :key="n"
            class="bg-surface-container-lowest rounded-lg p-5 border border-secondary-fixed-dim/25 shadow-soft"
          >
            <AppSkeleton :lines="5" height-class="h-8" />
          </div>
        </div>
      </div>
    </template>

    <!-- Initial latest error (no cached data yet) -->
    <ErrorState
      v-else-if="workspace.latestError.value && !workspace.latest.value"
      title="Gagal memuat data kolam"
      :message="workspace.latestError.value"
      @retry="retryLoad(workspace)"
    />

    <!-- Active Pond Workspace -->
    <template v-else-if="workspace.activePond.value">
      <!-- Page Header -->
      <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
        <div>
          <div class="flex flex-wrap items-center gap-2">
            <h2 class="text-headline-sm md:text-headline-md font-bold text-on-surface">
              {{ title }} · {{ workspace.activePond.value.name }}
            </h2>
            <span
              v-if="workspace.activePond.value.species"
              class="inline-flex items-center px-2.5 py-0.5 rounded-full bg-surface-container text-primary text-label-sm font-semibold"
            >
              {{ workspace.activePond.value.species.name }}
            </span>
          </div>
          <p v-if="subtitle" class="text-label-sm md:text-body-sm text-on-surface-variant mt-0.5">
            {{ subtitle }}
          </p>
        </div>

        <div class="flex items-center gap-2 self-start sm:self-center">
          <span
            v-if="workspace.reading.value?.recorded_at"
            class="inline-flex items-center gap-1.5 text-label-sm text-on-surface-variant bg-surface-container-lowest border border-outline-variant/30 px-3 py-1.5 rounded-full tnum"
          >
            <AppIcon name="schedule" :size="15" class="text-primary" />
            <span>Update: {{ formatWibDateTime(workspace.reading.value.recorded_at) }}</span>
          </span>

          <button
            type="button"
            class="inline-flex items-center gap-1.5 min-h-[44px] md:min-h-[36px] px-3 py-1.5 rounded-full bg-surface-container text-primary text-label-sm font-semibold hover:bg-surface-container-high transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
            @click="workspace.polling.refresh"
          >
            <AppIcon
              name="refresh"
              :size="15"
              :class="workspace.polling.isFetching.value ? 'animate-spin' : ''"
            />
            <span>Segarkan</span>
          </button>
        </div>
      </div>

      <!-- Offline / Unlinked / Sync Banners -->
      <div
        v-if="workspace.isDeviceOffline.value"
        role="status"
        class="rounded-lg bg-warning/15 border border-warning/35 px-4 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2"
      >
        <div class="flex items-start gap-2.5">
          <AppIcon name="warning" :size="20" class="text-warning-text shrink-0 mt-0.5" />
          <div class="text-body-sm">
            <p class="font-semibold text-on-surface">
              Perangkat {{ workspace.device.value.name }} sedang offline
            </p>
            <p class="text-on-surface-variant text-label-sm mt-0.5">
              Terakhir terhubung:
              <span class="font-medium text-on-surface tnum">
                {{ formatWibDateTime(workspace.device.value.last_seen_at) }}
              </span>
              · Mode otomatis, jadwal pakan, dan interlock tetap berjalan lokal di ESP32.
            </p>
          </div>
        </div>
        <StatusChip status="offline" class="self-start sm:self-center" />
      </div>

      <div
        v-else-if="workspace.latest.value && !workspace.device.value"
        class="rounded-lg bg-warning/15 border border-warning/35 px-4 py-3 flex items-center gap-2.5 text-body-sm text-on-surface"
      >
        <AppIcon name="router" :size="20" class="text-warning-text shrink-0" />
        <span>Kolam ini belum ditautkan ke perangkat ESP32. Pengiriman perintah kontrol dinonaktifkan.</span>
      </div>

      <div
        v-if="workspace.latestError.value && workspace.latest.value"
        role="alert"
        class="rounded-lg bg-danger/10 border border-danger/25 px-4 py-2.5 flex flex-wrap items-center justify-between gap-2 text-body-sm"
      >
        <div class="flex items-center gap-2 text-danger">
          <AppIcon name="error" :size="18" class="shrink-0" />
          <span>Pembaruan otomatis terganggu ({{ workspace.latestError.value }}).</span>
        </div>
        <AppButton variant="secondary" size="sm" @click="workspace.polling.refresh">
          <AppIcon name="refresh" :size="16" />
          <span>Muat Ulang</span>
        </AppButton>
      </div>

      <!-- Telemetry Snapshot -->
      <TelemetrySnapshotBar
        :reading="workspace.reading.value"
        :statuses="workspace.statuses.value"
        :offline="workspace.isDeviceOffline.value"
      />

      <!-- Command Lifecycle Banner -->
      <CommandStatusBanner
        :command="workspace.commandRunner.activeCommand.value"
        :submitting="workspace.commandRunner.isSubmitting.value"
        :rejection-error="workspace.commandRunner.rejectionError.value"
        @dismiss="workspace.commandRunner.dismissStatus()"
      />

      <!-- Main View Content -->
      <slot />
    </template>

    <AddPondModal
      :open="addPondOpen"
      @close="addPondOpen = false"
      @created="handlePondCreated"
    />
  </div>
</template>

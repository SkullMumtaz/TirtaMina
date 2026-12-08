<script setup>
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { usePondStore } from '@/stores/pond';
import { useAlertsStore } from '@/stores/alerts';
import AppIcon from '@/components/ui/AppIcon.vue';
import StatusChip from '@/components/ui/StatusChip.vue';

const route = useRoute();
const router = useRouter();
const pondStore = usePondStore();
const alertsStore = useAlertsStore();

const pageTitle = computed(() => route.meta?.title || 'Tirta Mina');
const deviceOnline = computed(() => {
  const latestDevice = pondStore.latest?.device;
  if (latestDevice && pondStore.latest?.pond?.id === pondStore.selectedPond?.id) {
    return Boolean(latestDevice.is_online);
  }
  return Boolean(pondStore.selectedPond?.device?.is_online);
});

function onSelectPond(event) {
  pondStore.selectPond(event.target.value);
}
</script>

<template>
  <header
    class="sticky top-0 z-30 bg-surface-container-lowest border-b border-outline-variant/30 shadow-soft h-16 px-4 md:px-space-xl flex items-center justify-between gap-3"
  >
    <div class="flex items-center gap-3 md:gap-5 min-w-0">
      <h1 class="hidden md:block text-headline-sm font-bold text-primary tracking-tight truncate">
        {{ pageTitle }}
      </h1>

      <div v-if="pondStore.ponds.length" class="relative inline-flex items-center min-w-0">
        <AppIcon
          name="pool"
          :size="18"
          class="absolute left-3 text-secondary pointer-events-none"
        />
        <select
          aria-label="Pilih kolam"
          :value="pondStore.selectedPond?.id"
          class="min-h-[44px] md:min-h-[40px] pl-9 pr-8 py-1.5 bg-surface-container-low border border-outline-variant/40 rounded-full text-label-md text-on-surface font-semibold focus:outline-none focus:ring-2 focus:ring-primary-container cursor-pointer appearance-none max-w-[190px] sm:max-w-xs truncate"
          @change="onSelectPond"
        >
          <option v-for="pond in pondStore.ponds" :key="pond.id" :value="pond.id">
            {{ pond.name }}
          </option>
        </select>
        <AppIcon
          name="arrow_drop_down"
          :size="18"
          class="absolute right-2.5 text-on-surface-variant pointer-events-none"
        />
      </div>

      <StatusChip
        v-if="pondStore.selectedPond"
        :status="deviceOnline ? 'online' : 'offline'"
        class="hidden sm:inline-flex"
      />
    </div>

    <div class="flex items-center gap-2 md:gap-4 shrink-0">
      <StatusChip
        v-if="pondStore.selectedPond"
        :status="deviceOnline ? 'online' : 'offline'"
        class="sm:hidden"
      />

      <button
        type="button"
        aria-label="Notifikasi"
        class="relative min-w-[44px] min-h-[44px] flex items-center justify-center rounded-full text-on-surface-variant hover:bg-surface-container hover:text-on-surface transition-colors"
        @click="router.push('/notifikasi')"
      >
        <AppIcon name="notifications" :size="22" />
        <span
          v-if="alertsStore.unreadCount > 0"
          class="absolute top-1.5 right-1.5 min-w-[18px] h-[18px] px-1 rounded-full bg-danger text-white text-[10px] font-bold flex items-center justify-center leading-none ring-2 ring-surface-container-lowest tnum"
        >
          {{ alertsStore.unreadCount > 99 ? '99+' : alertsStore.unreadCount }}
        </span>
      </button>
    </div>
  </header>
</template>

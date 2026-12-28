<script setup>
import { onMounted } from 'vue';
import { useAuthStore } from '@/stores/auth';
import { usePondStore } from '@/stores/pond';
import { useAlertsStore } from '@/stores/alerts';
import { usePolling } from '@/composables/usePolling';
import AppSidebar from './AppSidebar.vue';
import AppTopBar from './AppTopBar.vue';
import AppBottomNav from './AppBottomNav.vue';

const auth = useAuthStore();
const pondStore = usePondStore();
const alertsStore = useAlertsStore();
const alertCountPolling = usePolling(
  (signal) => alertsStore.fetchUnreadCount({ signal }),
  { intervalMs: 30000, maxBackoffMs: 60000 },
);

onMounted(() => {
  if (auth.isAuthenticated && !pondStore.ponds.length && !pondStore.loadingPonds) {
    pondStore.fetchPonds().catch(() => {});
  }
  if (auth.isAuthenticated) {
    alertCountPolling.start();
  }
});
</script>

<template>
  <div class="min-h-screen bg-surface text-on-surface flex">
    <AppSidebar />

    <div class="flex-1 md:ml-64 flex flex-col min-w-0 pb-20 md:pb-0">
      <AppTopBar />
      <main class="flex-1 px-4 py-4 md:p-space-xl max-w-[1600px] w-full mx-auto">
        <slot />
      </main>
    </div>

    <AppBottomNav />
  </div>
</template>

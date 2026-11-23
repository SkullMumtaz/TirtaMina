<script setup>
import { onMounted } from 'vue';
import { useAuthStore } from '@/stores/auth';
import { usePondStore } from '@/stores/pond';
import AppSidebar from './AppSidebar.vue';
import AppTopBar from './AppTopBar.vue';
import AppBottomNav from './AppBottomNav.vue';

const auth = useAuthStore();
const pondStore = usePondStore();

onMounted(() => {
  if (auth.isAuthenticated && !pondStore.ponds.length && !pondStore.loadingPonds) {
    pondStore.fetchPonds().catch(() => {});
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

<script setup>
import { computed } from 'vue';
import { RouterView, useRoute } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import AppShell from '@/components/layout/AppShell.vue';
import ToastContainer from '@/components/ui/ToastContainer.vue';

const route = useRoute();
const auth = useAuthStore();
const useShell = computed(
  () => Boolean(route.matched.length) && route.meta?.layout !== 'guest' && auth.isAuthenticated,
);
</script>

<template>
  <AppShell v-if="useShell">
    <RouterView />
  </AppShell>
  <RouterView v-else />
  <ToastContainer />
</template>

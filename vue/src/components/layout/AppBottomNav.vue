<script setup>
import { ref } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import { useAlertsStore } from '@/stores/alerts';
import AppIcon from '@/components/ui/AppIcon.vue';
import AppDialog from '@/components/ui/AppDialog.vue';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const alerts = useAlertsStore();
const moreOpen = ref(false);

const primaryItems = [
  { to: '/', label: 'Dashboard', icon: 'dashboard' },
  { to: '/kontrol', label: 'Kontrol', icon: 'tune' },
  { to: '/pakan', label: 'Pakan', icon: 'restaurant' },
  { to: '/riwayat', label: 'Riwayat', icon: 'history' },
];

const moreActive = () => ['/kolam', '/panen', '/notifikasi', '/pengaturan'].includes(route.path);

function go(path) {
  moreOpen.value = false;
  router.push(path);
}

async function handleLogout() {
  moreOpen.value = false;
  await auth.logout();
  router.push('/login');
}
</script>

<template>
  <nav
    class="md:hidden fixed bottom-0 inset-x-0 z-40 bg-surface-container-lowest border-t border-outline-variant/30 shadow-soft px-1 py-1.5 flex items-center justify-around"
    aria-label="Navigasi mobile"
  >
    <RouterLink
      v-for="item in primaryItems"
      :key="item.to"
      :to="item.to"
      class="flex flex-col items-center justify-center min-w-[56px] min-h-[44px] px-2 py-1 rounded-md transition-colors"
      :class="
        route.path === item.to
          ? 'bg-secondary-fixed text-primary font-semibold'
          : 'text-on-surface-variant hover:bg-surface-container-low'
      "
    >
      <AppIcon :name="item.icon" :size="20" />
      <span class="text-label-sm mt-0.5">{{ item.label }}</span>
    </RouterLink>

    <button
      type="button"
      class="relative flex flex-col items-center justify-center min-w-[56px] min-h-[44px] px-2 py-1 rounded-md transition-colors"
      :class="
        moreActive()
          ? 'bg-secondary-fixed text-primary font-semibold'
          : 'text-on-surface-variant hover:bg-surface-container-low'
      "
      @click="moreOpen = true"
    >
      <AppIcon name="more_horiz" :size="20" />
      <span class="text-label-sm mt-0.5">Lainnya</span>
      <span
        v-if="alerts.unreadCount > 0"
        class="absolute top-1 right-2.5 w-2 h-2 rounded-full bg-danger"
      />
    </button>
  </nav>

  <AppDialog :open="moreOpen" title="Menu Lainnya" @close="moreOpen = false">
    <div class="space-y-2">
      <button
        type="button"
        class="w-full min-h-[44px] flex items-center gap-3 px-4 py-2.5 rounded-md text-left text-body-md font-medium hover:bg-surface-container-low"
        @click="go('/kolam')"
      >
        <AppIcon name="water" :size="20" class="text-primary" />
        <span>Detail Kolam</span>
      </button>

      <button
        type="button"
        class="w-full min-h-[44px] flex items-center gap-3 px-4 py-2.5 rounded-md text-left text-body-md font-medium hover:bg-surface-container-low"
        @click="go('/panen')"
      >
        <AppIcon name="inventory_2" :size="20" class="text-primary" />
        <span>Catatan Panen</span>
      </button>

      <button
        type="button"
        class="w-full min-h-[44px] flex items-center justify-between px-4 py-2.5 rounded-md text-left text-body-md font-medium hover:bg-surface-container-low"
        @click="go('/notifikasi')"
      >
        <span class="flex items-center gap-3">
          <AppIcon name="notifications" :size="20" class="text-primary" />
          <span>Notifikasi</span>
        </span>
        <span
          v-if="alerts.unreadCount > 0"
          class="px-2 py-0.5 text-label-sm rounded-full bg-danger text-white font-bold tnum"
        >
          {{ alerts.unreadCount }}
        </span>
      </button>

      <button
        type="button"
        class="w-full min-h-[44px] flex items-center gap-3 px-4 py-2.5 rounded-md text-left text-body-md font-medium hover:bg-surface-container-low"
        @click="go('/pengaturan')"
      >
        <AppIcon name="settings" :size="20" class="text-primary" />
        <span>Pengaturan</span>
      </button>

      <div class="pt-2 border-t border-outline-variant/30">
        <button
          type="button"
          class="w-full min-h-[44px] flex items-center gap-3 px-4 py-2.5 rounded-md text-left text-body-md font-medium text-danger hover:bg-danger/10"
          @click="handleLogout"
        >
          <AppIcon name="logout" :size="20" />
          <span>Keluar ({{ auth.user?.name || 'Akun' }})</span>
        </button>
      </div>
    </div>
  </AppDialog>
</template>

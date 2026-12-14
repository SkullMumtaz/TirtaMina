<script setup>
import { computed } from 'vue';
import { RouterLink, useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import { useAlertsStore } from '@/stores/alerts';
import AppIcon from '@/components/ui/AppIcon.vue';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const alerts = useAlertsStore();

const navItems = computed(() => [
  { to: '/', label: 'Dashboard', icon: 'dashboard' },
  { to: '/kolam', label: 'Kolam', icon: 'water' },
  { to: '/kontrol', label: 'Kontrol', icon: 'tune' },
  { to: '/pakan', label: 'Pakan', icon: 'restaurant' },
  { to: '/panen', label: 'Catatan Panen', icon: 'inventory_2' },
  { to: '/riwayat', label: 'Riwayat', icon: 'history' },
  {
    to: '/notifikasi',
    label: 'Notifikasi',
    icon: 'notifications',
    badge: alerts.unreadCount,
  },
  { to: '/pengaturan', label: 'Pengaturan', icon: 'settings' },
]);

function isActive(path) {
  return route.path === path;
}

async function handleLogout() {
  await auth.logout();
  router.push('/login');
}
</script>

<template>
  <aside
    class="hidden md:flex fixed top-0 left-0 h-screen w-64 z-40 bg-surface-container-lowest border-r border-outline-variant/30 shadow-soft flex-col justify-between p-4"
  >
    <div class="space-y-6">
      <div class="flex items-center gap-3 px-2 pt-1">
        <div class="w-10 h-10 rounded-md bg-primary-container text-on-primary flex items-center justify-center shadow-soft">
          <AppIcon name="water" :size="24" />
        </div>
        <div>
          <span class="block text-headline-sm font-bold text-primary tracking-tight leading-tight">
            Tirta Mina
          </span>
          <span class="block text-label-sm text-on-surface-variant">Monitoring Akuakultur</span>
        </div>
      </div>

      <nav class="space-y-1" aria-label="Navigasi utama">
        <RouterLink
          v-for="item in navItems"
          :key="item.to"
          :to="item.to"
          class="flex items-center justify-between px-3.5 py-2.5 rounded text-label-lg transition-colors duration-150"
          :class="
            isActive(item.to)
              ? 'bg-surface-container text-primary font-semibold'
              : 'text-on-surface-variant hover:bg-surface-container-low hover:text-on-surface'
          "
        >
          <span class="flex items-center gap-3">
            <AppIcon :name="item.icon" :size="20" />
            <span>{{ item.label }}</span>
          </span>
          <span
            v-if="item.badge > 0"
            class="px-2 py-0.5 text-label-sm rounded-full bg-danger text-white font-bold tnum"
          >
            {{ item.badge > 99 ? '99+' : item.badge }}
          </span>
        </RouterLink>
      </nav>
    </div>

    <div class="pt-4 border-t border-outline-variant/30 space-y-2">
      <div class="flex items-center gap-3 px-2 py-2 rounded-md bg-surface-container-low">
        <div class="w-9 h-9 rounded-full bg-secondary-container text-primary flex items-center justify-center shrink-0">
          <AppIcon name="account_circle" :size="22" />
        </div>
        <div class="min-w-0 flex-1">
          <p class="text-label-md font-bold text-on-surface truncate">
            {{ auth.user?.name || 'Pengguna' }}
          </p>
          <p class="text-label-sm text-on-surface-variant uppercase tracking-wide">
            {{ auth.user?.role === 'admin' ? 'Admin' : 'Operator' }}
          </p>
        </div>
      </div>

      <button
        type="button"
        class="w-full flex items-center gap-2.5 px-3.5 py-2 rounded text-label-md text-on-surface-variant hover:bg-danger/10 hover:text-danger transition-colors"
        @click="handleLogout"
      >
        <AppIcon name="logout" :size="18" />
        <span>Keluar</span>
      </button>
    </div>
  </aside>
</template>

import { createRouter, createWebHistory } from 'vue-router';
import { useAuthStore } from '@/stores/auth';

const routes = [
  {
    path: '/login',
    name: 'login',
    component: () => import('@/views/LoginView.vue'),
    meta: { title: 'Masuk', layout: 'guest', guestOnly: true },
  },
  {
    path: '/auth/callback',
    name: 'auth-callback',
    component: () => import('@/views/AuthCallbackView.vue'),
    meta: { title: 'Autentikasi Google', layout: 'guest', guestOnly: true },
  },
  {
    path: '/set-password',
    name: 'set-password',
    component: () => import('@/views/SetPasswordView.vue'),
    meta: { title: 'Buat Kata Sandi', layout: 'guest', requiresAuth: true },
  },
  {
    path: '/',
    name: 'dashboard',
    component: () => import('@/views/DashboardView.vue'),
    meta: { title: 'Dashboard', requiresAuth: true },
  },
  {
    path: '/kolam',
    name: 'pond',
    component: () => import('@/views/PondView.vue'),
    meta: { title: 'Kolam', requiresAuth: true },
  },
  {
    path: '/kontrol',
    name: 'control',
    component: () => import('@/views/ControlView.vue'),
    meta: { title: 'Kontrol Aktuator', requiresAuth: true },
  },
  {
    path: '/pakan',
    name: 'feed',
    component: () => import('@/views/FeedView.vue'),
    meta: { title: 'Jadwal & Pakan', requiresAuth: true },
  },
  {
    path: '/panen',
    name: 'harvest',
    component: () => import('@/views/HarvestView.vue'),
    meta: { title: 'Catatan Panen', requiresAuth: true },
  },
  {
    path: '/riwayat',
    name: 'history',
    component: () => import('@/views/HistoryView.vue'),
    meta: { title: 'Riwayat & Ekspor', requiresAuth: true },
  },
  {
    path: '/notifikasi',
    name: 'notifications',
    component: () => import('@/views/NotificationsView.vue'),
    meta: { title: 'Notifikasi', requiresAuth: true },
  },
  {
    path: '/pengaturan',
    name: 'settings',
    component: () => import('@/views/SettingsView.vue'),
    meta: { title: 'Pengaturan', requiresAuth: true },
  },
  {
    path: '/:pathMatch(.*)*',
    redirect: '/',
  },
];

const router = createRouter({
  history: createWebHistory(),
  routes,
});

router.beforeEach(async (to) => {
  const auth = useAuthStore();
  const hadToken = Boolean(auth.token);

  if (auth.token && !auth.hydrated) {
    await auth.fetchMe();
  }

  if (to.meta.requiresAuth && !auth.isAuthenticated) {
    return {
      path: '/login',
      query: hadToken ? { expired: '1', redirect: to.fullPath } : { redirect: to.fullPath },
    };
  }

  if (auth.isAuthenticated && auth.needsPassword && to.path !== '/set-password') {
    return { path: '/set-password' };
  }

  if (auth.isAuthenticated && !auth.needsPassword && to.path === '/set-password') {
    return { path: '/' };
  }

  if (to.meta.guestOnly && auth.isAuthenticated) {
    return { path: '/' };
  }

  return true;
});

export default router;

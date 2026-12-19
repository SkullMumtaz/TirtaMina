<script setup>
import { computed, ref, watch } from 'vue';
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
const hasUnread = computed(() => alertsStore.unreadCount > 0);

const deviceOnline = computed(() => {
  const latestDevice = pondStore.latest?.device;
  if (latestDevice && pondStore.latest?.pond?.id === pondStore.selectedPond?.id) {
    return Boolean(latestDevice.is_online);
  }
  return Boolean(pondStore.selectedPond?.device?.is_online);
});

const showPopup = ref(false);
let hideTimer = null;

const latestUnreadAlert = computed(() => {
  const list = alertsStore.alerts || alertsStore.items || [];
  return list.find((item) => !item.read_at && !item.is_read) || list[0] || null;
});

function triggerPopup() {
  if (route.path === '/notifikasi') return;
  showPopup.value = true;
  clearTimeout(hideTimer);
  hideTimer = setTimeout(() => {
    showPopup.value = false;
  }, 8000);
}

function dismissPopup() {
  showPopup.value = false;
  clearTimeout(hideTimer);
}

function goToNotifications() {
  dismissPopup();
  router.push('/notifikasi');
}

watch(
  () => alertsStore.unreadCount,
  (newCount, oldCount = 0) => {
    if (newCount > oldCount && newCount > 0) {
      triggerPopup();
    } else if (newCount === 0) {
      dismissPopup();
    }
  },
  { immediate: true }
);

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
        <!-- Ikon Iwak & 2 Gelombang Air (Sesuai Gambar) -->
        <svg
          xmlns="http://w3.org"
          width="18"
          height="18"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          stroke-width="2"
          stroke-linecap="round"
          stroke-linejoin="round"
          aria-hidden="true"
          class="absolute left-3 text-secondary pointer-events-none"
        >
          <path d="M5 10.5c2.5-3.2 7.2-3.2 10 0l3.5-2.3v4.6L15 10.5c-2.8 3.2-7.5 3.2-10 0z" />
          <circle cx="8" cy="10.2" r="0.8" fill="currentColor" stroke="none" />
          <path d="M3 16.5c1.5-.9 3-.9 4.5 0s3 .9 4.5 0 3-.9 4.5 0 3 .9 4.5 0" />
          <path d="M4.5 19.5c1.5-.9 3-.9 4.5 0s3 .9 4.5 0 3-.9 4.5 0" />
        </svg>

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
        :class="[
          'relative min-w-[44px] min-h-[44px] flex items-center justify-center rounded-full transition-colors',
          hasUnread
            ? 'bg-danger/10 text-danger hover:bg-danger/15'
            : 'text-on-surface-variant hover:bg-surface-container hover:text-on-surface',
        ]"
        @click="goToNotifications"
      >
        <AppIcon
          name="notifications"
          :size="hasUnread ? 25 : 22"
          :class="{ 'bell-ring-attention': hasUnread }"
        />

        <span
          v-if="hasUnread"
          class="absolute top-1 right-1 flex items-center justify-center"
        >
          <span
            class="animate-ping absolute inline-flex h-full w-full rounded-full bg-danger opacity-75"
          ></span>
          <span
            class="relative min-w-[19px] h-[19px] px-1 rounded-full bg-danger text-white text-[10px] font-bold flex items-center justify-center leading-none ring-2 ring-surface-container-lowest tnum"
          >
            {{ alertsStore.unreadCount > 99 ? '99+' : alertsStore.unreadCount }}
          </span>
        </span>
      </button>
    </div>
  </header>

  <Transition name="alert-popup">
    <div
      v-if="showPopup && hasUnread"
      role="alert"
      class="fixed top-20 right-4 left-4 sm:left-auto sm:w-96 z-50 bg-surface-container-lowest border-l-4 border-danger rounded-2xl shadow-xl p-4 ring-1 ring-outline-variant/30"
    >
      <div class="flex items-start gap-3">
        <div
          class="w-9 h-9 rounded-full bg-danger/10 text-danger flex items-center justify-center shrink-0 mt-0.5"
        >
          <AppIcon name="warning" :size="20" />
        </div>

        <div class="flex-1 min-w-0">
          <div class="flex items-center justify-between gap-2">
            <p class="text-label-md font-bold text-on-surface truncate">
              {{
                alertsStore.unreadCount > 1
                  ? `${alertsStore.unreadCount} Peringatan Kolam Baru`
                  : latestUnreadAlert?.title || 'Peringatan Kolam Baru'
              }}
            </p>
            <button
              type="button"
              aria-label="Tutup peringatan"
              class="text-on-surface-variant hover:text-on-surface p-1 -mr-1 -mt-1 rounded-full"
              @click="dismissPopup"
            >
              <AppIcon name="close" :size="16" />
            </button>
          </div>

          <p class="text-body-sm text-on-surface-variant line-clamp-2 mt-0.5">
            {{
              latestUnreadAlert?.message ||
              'Terdeteksi kondisi parameter kolam yang perlu segera diperiksa.'
            }}
          </p>

          <div class="mt-3 flex items-center gap-3">
            <button
              type="button"
              class="px-3 py-1.5 rounded-full bg-danger text-white text-label-sm font-semibold hover:opacity-90 transition-opacity"
              @click="goToNotifications"
            >
              Lihat Notifikasi
            </button>
            <button
              type="button"
              class="text-label-sm font-medium text-on-surface-variant hover:text-on-surface"
              @click="dismissPopup"
            >
              Nanti saja
            </button>
          </div>
        </div>
      </div>
    </div>
  </Transition>
</template>

<style scoped>
@keyframes bellRingAttention {
  0%, 55%, 100% {
    transform: scale(1) rotate(0deg);
  }
  8% {
    transform: scale(1.22) rotate(16deg);
  }
  16% {
    transform: scale(1.22) rotate(-15deg);
  }
  24% {
    transform: scale(1.18) rotate(12deg);
  }
  32% {
    transform: scale(1.14) rotate(-10deg);
  }
  40% {
    transform: scale(1.08) rotate(6deg);
  }
  48% {
    transform: scale(1.03) rotate(-3deg);
  }
}

.bell-ring-attention {
  transform-origin: top center;
  animation: bellRingAttention 2.4s ease-in-out infinite;
}

.alert-popup-enter-active,
.alert-popup-leave-active {
  transition: all 0.28s cubic-bezier(0.16, 1, 0.3, 1);
}

.alert-popup-enter-from,
.alert-popup-leave-to {
  opacity: 0;
  transform: translateY(-12px) scale(0.96);
}
</style>

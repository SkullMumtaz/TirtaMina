<script setup>
import { computed } from 'vue';
import { formatWibTime } from '@/composables/useFormat';
import AppIcon from '@/components/ui/AppIcon.vue';

const props = defineProps({
  command: { type: Object, default: null },
  submitting: { type: Boolean, default: false },
  rejectionError: { type: String, default: '' },
});

const emit = defineEmits(['dismiss']);

const commandLabel = computed(() => {
  const cmd = props.command;
  if (!cmd) return '';
  if (cmd.type === 'feed') {
    const dur = cmd.payload?.duration_s;
    return dur ? `Pakan Manual (${dur} detik)` : 'Pakan Manual';
  }
  const actuatorName = cmd.type === 'heater' ? 'Heater' : cmd.type === 'filter' ? 'Filter Air' : cmd.type;
  const actionMap = { on: 'Nyalakan', off: 'Matikan', auto: 'Mode Otomatis' };
  const actionLabel = actionMap[cmd.payload?.action] || cmd.payload?.action || '';
  return `${actuatorName}: ${actionLabel}`;
});

const isTerminal = computed(() => {
  const s = props.command?.status;
  return s === 'acked' || s === 'failed' || s === 'timeout';
});

const stepIndex = computed(() => {
  const s = props.command?.status;
  if (s === 'acked' || s === 'failed' || s === 'timeout') return 3;
  if (s === 'sent') return 2;
  return 1;
});

const statusStyle = computed(() => {
  const s = props.command?.status;
  if (s === 'acked') {
    return {
      box: 'bg-secondary-container/40 border-nominal/40',
      badge: 'bg-nominal text-white',
      label: 'Dikonfirmasi ESP32',
      icon: 'check_circle',
      iconClass: 'text-nominal',
    };
  }
  if (s === 'failed' || s === 'timeout') {
    return {
      box: 'bg-danger/10 border-danger/35',
      badge: 'bg-danger text-white',
      label: s === 'timeout' ? 'Timeout' : 'Gagal',
      icon: 'error',
      iconClass: 'text-danger',
    };
  }
  if (s === 'sent') {
    return {
      box: 'bg-surface-container-low border-primary/35',
      badge: 'bg-primary-container text-on-primary',
      label: 'Terkirim ke ESP32',
      icon: 'sync',
      iconClass: 'text-primary animate-spin',
    };
  }
  return {
    box: 'bg-surface-container-low border-secondary-fixed-dim/50',
    badge: 'bg-secondary text-on-secondary',
    label: 'Pending (Antrean)',
    icon: 'hourglass_top',
    iconClass: 'text-secondary animate-pulse',
  };
});
</script>

<template>
  <div v-if="submitting" role="status" class="rounded-lg bg-surface-container-low border border-primary/30 px-4 py-3 flex items-center gap-3">
    <AppIcon name="progress_activity" :size="20" class="text-primary animate-spin shrink-0" />
    <div class="text-body-sm">
      <p class="font-semibold text-on-surface">Mengirim perintah ke server...</p>
      <p class="text-label-sm text-on-surface-variant">Memeriksa aturan interlock dan batas aman kolam.</p>
    </div>
  </div>

  <div
    v-else-if="command"
    role="status"
    class="rounded-lg border p-4 shadow-soft space-y-3"
    :class="statusStyle.box"
  >
    <div class="flex flex-wrap items-start justify-between gap-2">
      <div class="flex items-start gap-2.5 min-w-0">
        <AppIcon :name="statusStyle.icon" :size="20" class="shrink-0 mt-0.5" :class="statusStyle.iconClass" />
        <div class="min-w-0">
          <div class="flex flex-wrap items-center gap-2">
            <span class="text-label-lg font-bold text-on-surface">{{ commandLabel }}</span>
            <span class="px-2.5 py-0.5 rounded-full text-label-sm font-semibold" :class="statusStyle.badge">
              {{ statusStyle.label }}
            </span>
          </div>
          <p class="text-label-sm text-on-surface-variant mt-0.5 tnum">
            Dibuat {{ formatWibTime(command.created_at) }}
            <template v-if="command.sent_at"> · Terkirim {{ formatWibTime(command.sent_at) }}</template>
            <template v-if="command.acked_at"> · Selesai {{ formatWibTime(command.acked_at) }}</template>
          </p>
        </div>
      </div>

      <button
        v-if="isTerminal"
        type="button"
        aria-label="Tutup status perintah"
        class="min-w-[44px] min-h-[44px] md:min-w-[36px] md:min-h-[36px] flex items-center justify-center rounded-full text-on-surface-variant hover:bg-surface-container-lowest/60 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
        @click="emit('dismiss')"
      >
        <AppIcon name="close" :size="18" />
      </button>
    </div>

    <!-- Stepper: Pending -> Sent -> Acked / Failed -->
    <div class="grid grid-cols-3 gap-2 pt-1">
      <div class="flex items-center gap-1.5 text-label-sm">
        <span
          class="w-5 h-5 rounded-full flex items-center justify-center text-[11px] font-bold shrink-0"
          :class="stepIndex >= 1 ? 'bg-primary text-on-primary' : 'bg-surface-container-highest text-outline'"
        >
          1
        </span>
        <span class="truncate font-medium text-on-surface">Pending</span>
      </div>

      <div class="flex items-center gap-1.5 text-label-sm">
        <span
          class="w-5 h-5 rounded-full flex items-center justify-center text-[11px] font-bold shrink-0"
          :class="stepIndex >= 2 ? 'bg-primary text-on-primary' : 'bg-surface-container-highest text-outline'"
        >
          2
        </span>
        <span class="truncate font-medium" :class="stepIndex >= 2 ? 'text-on-surface' : 'text-outline'">
          Terkirim
        </span>
      </div>

      <div class="flex items-center gap-1.5 text-label-sm">
        <span
          class="w-5 h-5 rounded-full flex items-center justify-center text-[11px] font-bold shrink-0"
          :class="
            command.status === 'acked'
              ? 'bg-nominal text-white'
              : command.status === 'failed' || command.status === 'timeout'
                ? 'bg-danger text-white'
                : 'bg-surface-container-highest text-outline'
          "
        >
          3
        </span>
        <span
          class="truncate font-medium"
          :class="
            command.status === 'acked'
              ? 'text-nominal font-semibold'
              : command.status === 'failed' || command.status === 'timeout'
                ? 'text-danger font-semibold'
                : 'text-outline'
          "
        >
          {{
            command.status === 'failed'
              ? 'Gagal'
              : command.status === 'timeout'
                ? 'Timeout'
                : 'Dikonfirmasi'
          }}
        </span>
      </div>
    </div>

    <p
      v-if="command.status === 'pending' || command.status === 'sent'"
      class="text-label-sm text-on-surface-variant"
    >
      Kontrol aktuator dinonaktifkan sementara hingga perangkat mengonfirmasi perintah ini.
    </p>

    <div
      v-if="(command.status === 'failed' || command.status === 'timeout') && (command.reason || rejectionError)"
      class="p-2.5 rounded bg-surface-container-lowest border border-danger/25 text-body-sm text-danger font-medium"
    >
      {{ command.reason || rejectionError }}
    </div>
  </div>

  <div
    v-else-if="rejectionError"
    role="alert"
    class="rounded-lg bg-danger/10 border border-danger/35 px-4 py-3 flex items-start justify-between gap-3"
  >
    <div class="flex items-start gap-2.5 min-w-0">
      <AppIcon name="security" :size="20" class="text-danger shrink-0 mt-0.5" />
      <div class="text-body-sm">
        <p class="font-bold text-danger">Perintah Ditolak (Pengaman / Batas Kolam)</p>
        <p class="text-on-surface mt-0.5">{{ rejectionError }}</p>
      </div>
    </div>
    <button
      type="button"
      aria-label="Tutup pesan penolakan"
      class="min-w-[44px] min-h-[44px] md:min-w-[36px] md:min-h-[36px] flex items-center justify-center rounded-full text-on-surface-variant hover:bg-surface-container-lowest/60 shrink-0 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
      @click="emit('dismiss')"
    >
      <AppIcon name="close" :size="18" />
    </button>
  </div>
</template>

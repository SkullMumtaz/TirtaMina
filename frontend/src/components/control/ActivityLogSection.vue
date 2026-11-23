<script setup>
import { formatWibDateTime } from '@/composables/useFormat';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import AppSkeleton from '@/components/ui/AppSkeleton.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import ErrorState from '@/components/ui/ErrorState.vue';
import StatusChip from '@/components/ui/StatusChip.vue';

const props = defineProps({
  logs: { type: Array, default: () => [] },
  meta: { type: Object, default: null },
  filters: { type: Object, default: () => ({ actuator: '', source: '', page: 1 }) },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
});

const emit = defineEmits(['filter-change', 'retry']);

const ACTUATOR_LABELS = {
  heater: 'Heater',
  filter: 'Filter Air',
  feeder: 'Feeder Pakan',
};

const ACTUATOR_ICONS = {
  heater: 'mode_heat',
  filter: 'water_pump',
  feeder: 'restaurant',
};

const SOURCE_LABELS = {
  manual: 'Manual',
  auto: 'Otomatis',
  interlock: 'Interlock',
  schedule: 'Terjadwal',
};

function sourceChipStatus(source) {
  if (source === 'interlock') return 'danger';
  if (source === 'auto' || source === 'schedule') return 'normal';
  return 'info';
}
</script>

<template>
  <AppCard class="space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div class="flex items-center gap-2.5">
        <div class="w-9 h-9 rounded-md bg-surface-container text-primary flex items-center justify-center shrink-0">
          <AppIcon name="history_toggle_off" :size="20" />
        </div>
        <div>
          <h3 class="text-headline-sm font-bold text-on-surface">Log Aktivitas Aktuator</h3>
          <p class="text-label-sm text-on-surface-variant">Riwayat perubahan status relay &amp; interlock</p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <select
          aria-label="Filter aktuator"
          :value="filters.actuator"
          class="min-h-[44px] md:h-9 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-label-md text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
          @change="emit('filter-change', { actuator: $event.target.value, page: 1 })"
        >
          <option value="">Semua Aktuator</option>
          <option value="heater">Heater</option>
          <option value="filter">Filter Air</option>
          <option value="feeder">Feeder</option>
        </select>

        <select
          aria-label="Filter sumber"
          :value="filters.source"
          class="min-h-[44px] md:h-9 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-label-md text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
          @change="emit('filter-change', { source: $event.target.value, page: 1 })"
        >
          <option value="">Semua Sumber</option>
          <option value="manual">Manual</option>
          <option value="auto">Otomatis</option>
          <option value="interlock">Interlock</option>
          <option value="schedule">Terjadwal</option>
        </select>
      </div>
    </div>

    <div v-if="loading && !logs.length" class="py-2">
      <AppSkeleton :lines="4" height-class="h-10" />
    </div>

    <ErrorState
      v-else-if="error"
      title="Gagal memuat log aktivitas"
      :message="error"
      @retry="emit('retry')"
    />

    <EmptyState
      v-else-if="!logs.length"
      icon="history_toggle_off"
      title="Belum ada aktivitas aktuator"
      description="Perubahan status heater, filter, dan interlock akan tercatat di sini."
    />

    <ul v-else class="divide-y divide-outline-variant/25">
      <li
        v-for="item in logs"
        :key="item.id"
        class="py-3 first:pt-0 last:pb-0 flex items-start justify-between gap-3"
      >
        <div class="flex items-start gap-3 min-w-0">
          <div
            class="w-9 h-9 rounded-md flex items-center justify-center shrink-0 mt-0.5"
            :class="
              item.source === 'interlock'
                ? 'bg-danger/10 text-danger'
                : item.state
                  ? 'bg-secondary-container text-primary'
                  : 'bg-surface-container-low text-on-surface-variant'
            "
          >
            <AppIcon :name="ACTUATOR_ICONS[item.actuator] || 'tune'" :size="18" />
          </div>
          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <span class="text-body-sm font-bold text-on-surface">
                {{ ACTUATOR_LABELS[item.actuator] || item.actuator }}
                {{ item.state ? 'Dinyalakan' : 'Dimatikan' }}
              </span>
              <StatusChip
                :status="sourceChipStatus(item.source)"
                :label="SOURCE_LABELS[item.source] || item.source"
                :dot="false"
              />
            </div>
            <p class="text-label-sm text-on-surface-variant mt-0.5 tnum">
              {{ formatWibDateTime(item.at) }}
            </p>
          </div>
        </div>

        <span
          class="text-label-sm font-semibold px-2.5 py-1 rounded-full shrink-0"
          :class="
            item.state
              ? 'bg-secondary-container/70 text-on-surface'
              : 'bg-surface-container text-on-surface-variant'
          "
        >
          {{ item.state ? 'ON' : 'OFF' }}
        </span>
      </li>
    </ul>

    <div
      v-if="meta && meta.last_page > 1"
      class="pt-3 border-t border-outline-variant/25 flex items-center justify-between gap-2 text-label-sm text-on-surface-variant"
    >
      <span class="tnum">Halaman {{ meta.current_page }} dari {{ meta.last_page }}</span>
      <div class="flex items-center gap-2">
        <AppButton
          variant="secondary"
          size="sm"
          :disabled="meta.current_page <= 1"
          @click="emit('filter-change', { page: meta.current_page - 1 })"
        >
          Sebelumnya
        </AppButton>
        <AppButton
          variant="secondary"
          size="sm"
          :disabled="meta.current_page >= meta.last_page"
          @click="emit('filter-change', { page: meta.current_page + 1 })"
        >
          Berikutnya
        </AppButton>
      </div>
    </div>
  </AppCard>
</template>

<script setup>
import { formatWibDateTime } from '@/composables/useFormat';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import AppSkeleton from '@/components/ui/AppSkeleton.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import ErrorState from '@/components/ui/ErrorState.vue';
import StatusChip from '@/components/ui/StatusChip.vue';

defineProps({
  logs: { type: Array, default: () => [] },
  meta: { type: Object, default: null },
  filters: { type: Object, default: () => ({ source: '', result: '', page: 1 }) },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
});

const emit = defineEmits(['filter-change', 'retry']);

const RESULT_MAP = {
  ok: { status: 'normal', label: 'Berhasil' },
  failed: { status: 'danger', label: 'Gagal' },
  skipped: { status: 'warning', label: 'Dilewati' },
};

function formatEstGrams(val) {
  const num = Number(val);
  if (!Number.isFinite(num) || num <= 0) return '';
  return num >= 100 ? Math.round(num) : Number(num.toFixed(1));
}
</script>

<template>
  <AppCard class="space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div class="flex items-center gap-2.5">
        <div class="w-9 h-9 rounded-md bg-surface-container text-secondary flex items-center justify-center shrink-0">
          <AppIcon name="history" :size="20" />
        </div>
        <div>
          <h3 class="text-headline-sm font-bold text-on-surface">Log Pemberian Pakan</h3>
          <p class="text-label-sm text-on-surface-variant">Riwayat pakan manual dan terjadwal ESP32</p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <select
          aria-label="Filter sumber pakan"
          :value="filters.source"
          class="min-h-[44px] md:h-9 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-label-md text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
          @change="emit('filter-change', { source: $event.target.value, page: 1 })"
        >
          <option value="">Semua Sumber</option>
          <option value="manual">Manual</option>
          <option value="schedule">Terjadwal</option>
        </select>

        <select
          aria-label="Filter hasil pakan"
          :value="filters.result"
          class="min-h-[44px] md:h-9 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-label-md text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
          @change="emit('filter-change', { result: $event.target.value, page: 1 })"
        >
          <option value="">Semua Hasil</option>
          <option value="ok">Berhasil</option>
          <option value="failed">Gagal</option>
          <option value="skipped">Dilewati</option>
        </select>
      </div>
    </div>

    <div v-if="loading && !logs.length" class="py-2">
      <AppSkeleton :lines="4" height-class="h-10" />
    </div>

    <ErrorState
      v-else-if="error"
      title="Gagal memuat log pakan"
      :message="error"
      @retry="emit('retry')"
    />

    <EmptyState
      v-else-if="!logs.length"
      icon="restaurant"
      title="Belum ada riwayat pemberian pakan"
      description="Pemberian pakan manual maupun otomatis terjadwal akan tercatat di sini."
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
              item.result === 'ok'
                ? 'bg-secondary-container text-primary'
                : item.result === 'failed'
                  ? 'bg-danger/10 text-danger'
                  : 'bg-warning/15 text-warning-text'
            "
          >
            <AppIcon :name="item.source === 'schedule' ? 'alarm' : 'door_open'" :size="18" />
          </div>

          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <span class="text-body-sm font-bold text-on-surface tnum">
                {{ item.source === 'schedule' ? 'Pakan Terjadwal' : 'Pakan Manual' }}
                · {{ item.duration_s }} detik
              </span>
              <span
                v-if="item.est_grams !== null && item.est_grams !== undefined && Number(item.est_grams) > 0"
                class="text-label-sm font-semibold text-secondary tnum"
              >
                (± {{ formatEstGrams(item.est_grams) }} g setelah kalibrasi)
              </span>
            </div>

            <p class="text-label-sm text-on-surface-variant mt-0.5 tnum">
              {{ formatWibDateTime(item.fed_at) }}
            </p>
            <p v-if="item.reason" class="text-label-sm text-danger mt-0.5">
              {{ item.reason }}
            </p>
          </div>
        </div>

        <StatusChip
          :status="(RESULT_MAP[item.result] || { status: 'unknown' }).status"
          :label="(RESULT_MAP[item.result] || { label: item.result }).label"
          class="shrink-0"
        />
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

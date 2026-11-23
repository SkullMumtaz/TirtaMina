<script setup>
import { formatMetricValue } from '@/composables/useFormat';
import AppIcon from '@/components/ui/AppIcon.vue';
import StatusChip from '@/components/ui/StatusChip.vue';

defineProps({
  reading: { type: Object, default: null },
  statuses: { type: Object, default: () => ({}) },
  offline: { type: Boolean, default: false },
});
</script>

<template>
  <div class="grid grid-cols-1 sm:grid-cols-3 gap-2 md:gap-3">
    <div class="bg-surface-container-lowest rounded-lg p-3 border border-secondary-fixed-dim/25 shadow-soft min-w-0">
      <div class="flex items-center justify-between gap-1 text-on-surface-variant">
        <span class="text-label-sm font-semibold truncate">Suhu Air</span>
        <AppIcon name="device_thermostat" :size="16" class="text-secondary shrink-0" />
      </div>
      <div class="mt-1 flex items-baseline gap-1">
        <span class="text-headline-sm font-bold text-on-surface tnum" :class="offline ? 'opacity-60' : ''">
          {{ formatMetricValue(reading?.water_temp_c, 1) }}
        </span>
        <span class="text-label-sm text-on-surface-variant">°C</span>
      </div>
      <div class="mt-1.5">
        <StatusChip :status="statuses.water_temp_c || 'unknown'" />
      </div>
    </div>

    <div class="bg-surface-container-lowest rounded-lg p-3 border border-secondary-fixed-dim/25 shadow-soft min-w-0">
      <div class="flex items-center justify-between gap-1 text-on-surface-variant">
        <span class="text-label-sm font-semibold truncate">pH Air</span>
        <AppIcon name="water_ph" :size="16" class="text-secondary shrink-0" />
      </div>
      <div class="mt-1 flex items-baseline gap-1">
        <span class="text-headline-sm font-bold text-on-surface tnum" :class="offline ? 'opacity-60' : ''">
          {{ formatMetricValue(reading?.ph, 2) }}
        </span>
        <span class="text-label-sm text-on-surface-variant">pH</span>
      </div>
      <div class="mt-1.5">
        <StatusChip :status="statuses.ph || 'unknown'" />
      </div>
    </div>

    <div class="bg-surface-container-lowest rounded-lg p-3 border border-secondary-fixed-dim/25 shadow-soft min-w-0">
      <div class="flex items-center justify-between gap-1 text-on-surface-variant">
        <span class="text-label-sm font-semibold truncate">Tinggi Air</span>
        <AppIcon name="waves" :size="16" class="text-secondary shrink-0" />
      </div>
      <div class="mt-1 flex items-baseline gap-1">
        <span class="text-headline-sm font-bold text-on-surface tnum" :class="offline ? 'opacity-60' : ''">
          {{ formatMetricValue(reading?.water_level_cm, 1) }}
        </span>
        <span class="text-label-sm text-on-surface-variant">cm</span>
      </div>
      <div class="mt-1.5">
        <StatusChip :status="statuses.water_level_cm || 'unknown'" />
      </div>
    </div>
  </div>
</template>

<script setup>
import AppIcon from './AppIcon.vue';

defineProps({
  icon: { type: String, default: 'info' },
  title: { type: String, default: 'Belum ada data' },
  description: { type: String, default: '' },
});
</script>

<template>
  <div class="flex flex-col items-center justify-center text-center py-10 px-4 rounded-lg bg-secondary-container/25 border border-secondary-fixed-dim/20">
    <div class="w-12 h-12 rounded-full bg-surface-container-lowest text-primary flex items-center justify-center mb-3 shadow-soft">
      <AppIcon :name="icon" :size="24" />
    </div>
    <p class="text-label-lg font-semibold text-on-surface">{{ title }}</p>
    <p v-if="description" class="mt-1 text-body-sm text-on-surface-variant max-w-sm">
      {{ description }}
    </p>
    <div v-if="$slots.action" class="mt-4">
      <slot name="action" />
    </div>
  </div>
</template>

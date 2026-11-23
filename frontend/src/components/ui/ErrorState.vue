<script setup>
import AppButton from './AppButton.vue';
import AppIcon from './AppIcon.vue';

defineProps({
  title: { type: String, default: 'Gagal memuat data' },
  message: { type: String, default: 'Terjadi gangguan saat mengambil data dari server.' },
  retryLabel: { type: String, default: 'Coba Lagi' },
});

const emit = defineEmits(['retry']);
</script>

<template>
  <div class="flex flex-col items-center justify-center text-center py-8 px-4 rounded-lg bg-danger/10 border border-danger/25">
    <div class="w-11 h-11 rounded-full bg-danger/15 text-danger flex items-center justify-center mb-3">
      <AppIcon name="error" :size="24" />
    </div>
    <p class="text-label-lg font-semibold text-on-surface">{{ title }}</p>
    <p class="mt-1 text-body-sm text-on-surface-variant max-w-md">{{ message }}</p>
    <div class="mt-4">
      <AppButton variant="secondary" size="sm" @click="emit('retry')">
        <AppIcon name="refresh" :size="16" />
        <span>{{ retryLabel }}</span>
      </AppButton>
    </div>
  </div>
</template>

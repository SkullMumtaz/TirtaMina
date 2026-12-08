<script setup>
import { useToast } from '@/composables/useToast';
import AppIcon from './AppIcon.vue';

const { toasts, dismiss } = useToast();
</script>

<template>
  <Teleport to="body">
    <div
      aria-live="polite"
      class="fixed bottom-20 md:bottom-6 right-4 z-[60] flex flex-col gap-2 max-w-sm w-[calc(100vw-2rem)] pointer-events-none"
    >
      <div
        v-for="toast in toasts"
        :key="toast.id"
        role="status"
        class="pointer-events-auto flex items-center gap-2.5 px-4 py-3 rounded-lg bg-surface-container-lowest border shadow-modal text-body-sm font-medium"
        :class="
          toast.type === 'error'
            ? 'border-danger/40 text-danger'
            : 'border-nominal/40 text-nominal'
        "
      >
        <AppIcon
          :name="toast.type === 'error' ? 'error' : 'check_circle'"
          :size="18"
          class="shrink-0"
        />
        <span class="flex-1 text-on-surface">{{ toast.message }}</span>
        <button
          type="button"
          aria-label="Tutup notifikasi"
          class="p-1 rounded-full text-on-surface-variant hover:bg-surface-container-low shrink-0"
          @click="dismiss(toast.id)"
        >
          <AppIcon name="close" :size="16" />
        </button>
      </div>
    </div>
  </Teleport>
</template>

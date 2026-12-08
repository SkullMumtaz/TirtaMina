<script setup>
import { onBeforeUnmount, onMounted } from 'vue';
import AppIcon from './AppIcon.vue';

const props = defineProps({
  open: { type: Boolean, default: false },
  title: { type: String, default: '' },
});

const emit = defineEmits(['close']);

function onKeydown(e) {
  if (e.key === 'Escape' && props.open) {
    emit('close');
  }
}

onMounted(() => window.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => window.removeEventListener('keydown', onKeydown));
</script>

<template>
  <Teleport to="body">
    <div
      v-if="open"
      class="fixed inset-0 z-50 flex items-end md:items-center justify-center bg-on-surface/40 backdrop-blur-[2px]"
      role="dialog"
      aria-modal="true"
      :aria-label="title || 'Dialog'"
      @click.self="emit('close')"
    >
      <div
        class="w-full md:max-w-md bg-surface-container-lowest rounded-t-xl md:rounded-lg shadow-modal border border-secondary-fixed-dim/25 p-5 max-h-[85vh] overflow-y-auto"
      >
        <div class="md:hidden w-10 h-1 bg-outline-variant rounded-full mx-auto mb-3" />
        <div class="flex items-center justify-between gap-3 mb-4">
          <h3 class="text-headline-sm font-semibold text-on-surface">{{ title }}</h3>
          <button
            type="button"
            aria-label="Tutup"
            class="min-w-[44px] min-h-[44px] -mr-2 flex items-center justify-center rounded-full text-on-surface-variant hover:bg-surface-container-low"
            @click="emit('close')"
          >
            <AppIcon name="close" :size="20" />
          </button>
        </div>
        <slot />
        <div v-if="$slots.footer" class="mt-5 pt-4 border-t border-outline-variant/30 flex justify-end gap-2">
          <slot name="footer" />
        </div>
      </div>
    </div>
  </Teleport>
</template>

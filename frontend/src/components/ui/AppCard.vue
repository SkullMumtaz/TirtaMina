<script setup>
defineProps({
  padding: { type: String, default: 'p-4 md:p-5' },
  interactive: { type: Boolean, default: false },
});
</script>

<template>
  <div
    class="bg-surface-container-lowest rounded-lg border border-secondary-fixed-dim/25 shadow-soft"
    :class="[padding, interactive ? 'transition-shadow hover:shadow-elevated' : '']"
  >
    <slot />
  </div>
</template>

<script setup>
defineProps({
  lines: { type: Number, default: 3 },
  heightClass: { type: String, default: 'h-4' },
});
</script>

<template>
  <div class="animate-pulse space-y-2.5" aria-hidden="true">
    <div
      v-for="n in lines"
      :key="n"
      class="rounded bg-secondary-container/45"
      :class="[heightClass, n === lines && lines > 1 ? 'w-2/3' : 'w-full']"
    />
  </div>
</template>

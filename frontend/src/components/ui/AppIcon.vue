<script setup>
import { computed } from 'vue';
import { MATERIAL_ICONS } from '@/assets/icons/materialSymbols';

const props = defineProps({
  name: { type: String, required: true },
  size: { type: [Number, String], default: 20 },
});

const pathData = computed(() => MATERIAL_ICONS[props.name] || MATERIAL_ICONS.info);
</script>

<template>
  <svg
    :width="size"
    :height="size"
    viewBox="0 -960 960 960"
    fill="currentColor"
    aria-hidden="true"
    class="inline-block shrink-0"
  >
    <path :d="pathData" />
  </svg>
</template>

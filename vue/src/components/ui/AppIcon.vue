<script setup>
import { computed } from 'vue';
import { MATERIAL_ICONS } from '@/assets/icons/materialSymbols';

const props = defineProps({
  name: { type: String, required: true },
  size: { type: [Number, String], default: 20 },
});

const FISH_POOL_PATH =
  'M620-520q25 0 42.5-17.5T680-580q0-25-17.5-42.5T620-640q-25 0-42.5 17.5T560-580q0 25 17.5 42.5T620-520ZM80-200v-80q42 0 77-15.5t65-44.5q30 29 65 44.5t75 15.5q40 0 75-15.5t65-44.5q30 29 65 44.5t75 15.5q40 0 75-15.5t65-44.5q30 29 65 44.5t73 15.5v80q-42 0-79-14.5T740-256q-30 27-67 41.5T596-200q-40 0-77-14.5T452-256q-30 27-67 41.5T308-200q-40 0-77-14.5T164-256q-26 22-56.5 39T80-200Zm240-200q-66 0-121.5-30.5T104-514l-24-36 24-36q39-53 94.5-83.5T320-700q75 0 137 37t97 103l126-100v220L554-540q-35 66-97 103t-137 37Zm0-80q55 0 99.5-26.5T488-580q-24-47-68.5-73.5T320-680q-47 0-88 21.5T160-580q31 57 72 78.5T320-480Z';

const pathData = computed(() => {
  if (props.name === 'pool') {
    return FISH_POOL_PATH;
  }
  return MATERIAL_ICONS[props.name] || MATERIAL_ICONS.info;
});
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

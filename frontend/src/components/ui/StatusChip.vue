<script setup>
import { computed } from 'vue';

const props = defineProps({
  status: {
    type: String,
    default: 'unknown',
    validator: (v) =>
      ['normal', 'warning', 'danger', 'unknown', 'online', 'offline', 'info'].includes(v),
  },
  label: { type: String, default: '' },
  dot: { type: Boolean, default: true },
});

const CONFIG = {
  normal: {
    text: 'Normal',
    classes: 'bg-secondary-container text-on-surface',
    dotClass: 'bg-nominal',
  },
  online: {
    text: 'Online',
    classes: 'bg-secondary-container text-on-surface',
    dotClass: 'bg-nominal animate-pulse',
  },
  warning: {
    text: 'Waspada',
    classes: 'bg-warning/15 text-warning-text',
    dotClass: 'bg-warning',
  },
  danger: {
    text: 'Bahaya',
    classes: 'bg-danger/15 text-danger',
    dotClass: 'bg-danger',
  },
  offline: {
    text: 'Offline',
    classes: 'bg-danger/15 text-danger',
    dotClass: 'bg-danger',
  },
  info: {
    text: 'Info',
    classes: 'bg-surface-container text-primary',
    dotClass: 'bg-primary-container',
  },
  unknown: {
    text: 'Tidak Diketahui',
    classes: 'bg-surface-container text-on-surface-variant',
    dotClass: 'bg-outline',
  },
};

const current = computed(() => CONFIG[props.status] || CONFIG.unknown);
</script>

<template>
  <span
    class="inline-flex items-center gap-1.5 rounded-full px-3 py-1 text-label-md whitespace-nowrap"
    :class="current.classes"
  >
    <span v-if="dot" class="w-1.5 h-1.5 rounded-full shrink-0" :class="current.dotClass" />
    <span>{{ label || current.text }}</span>
  </span>
</template>

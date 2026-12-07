<script setup>
import { computed } from 'vue';

const props = defineProps({
  variant: {
    type: String,
    default: 'primary',
    validator: (v) => ['primary', 'secondary', 'danger', 'danger-outline', 'ghost'].includes(v),
  },
  size: {
    type: String,
    default: 'md',
    validator: (v) => ['sm', 'md', 'lg'].includes(v),
  },
  type: { type: String, default: 'button' },
  loading: { type: Boolean, default: false },
  disabled: { type: Boolean, default: false },
  block: { type: Boolean, default: false },
});

const variantClasses = computed(() => {
  switch (props.variant) {
    case 'secondary':
      return 'border border-secondary-fixed-dim bg-transparent text-on-surface hover:bg-secondary-container/25';
    case 'danger':
      return 'bg-danger text-white hover:bg-danger/90';
    case 'danger-outline':
      return 'border border-danger bg-transparent text-danger hover:bg-error-container/50';
    case 'ghost':
      return 'bg-transparent text-on-surface-variant hover:bg-surface-container-low hover:text-on-surface';
    default:
      return 'bg-primary-container text-on-primary hover:bg-primary';
  }
});

const sizeClasses = computed(() => {
  switch (props.size) {
    case 'sm':
      return 'min-h-[44px] md:min-h-[36px] px-3 py-1.5 text-label-md';
    case 'lg':
      return 'min-h-[48px] px-5 py-3 text-label-lg';
    default:
      return 'min-h-[44px] px-4 py-2.5 text-label-lg';
  }
});
</script>

<template>
  <button
    :type="type"
    :disabled="disabled || loading"
    class="inline-flex items-center justify-center gap-2 rounded font-semibold transition-all duration-150 active:scale-[0.98] disabled:opacity-50 disabled:pointer-events-none focus:outline-none focus:ring-2 focus:ring-secondary-fixed-dim/50"
    :class="[variantClasses, sizeClasses, block ? 'w-full' : '']"
  >
    <span
      v-if="loading"
      class="h-4 w-4 animate-spin rounded-full border-2 border-current border-t-transparent"
      aria-hidden="true"
    />
    <slot />
  </button>
</template>

import { ref } from 'vue';

const toasts = ref([]);
let nextId = 1;

function show({ message, type = 'success', duration = 4000 }) {
  const id = nextId++;
  toasts.value.push({ id, message, type });

  if (duration > 0) {
    setTimeout(() => {
      dismiss(id);
    }, duration);
  }

  return id;
}

function dismiss(id) {
  toasts.value = toasts.value.filter((t) => t.id !== id);
}

export function useToast() {
  return {
    toasts,
    show,
    success: (message, duration = 4000) => show({ message, type: 'success', duration }),
    error: (message, duration = 5000) => show({ message, type: 'error', duration }),
    dismiss,
  };
}

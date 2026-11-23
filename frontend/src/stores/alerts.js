import { ref } from 'vue';
import { defineStore } from 'pinia';

export const useAlertsStore = defineStore('alerts', () => {
  const unreadCount = ref(0);

  function setUnreadCount(count) {
    unreadCount.value = Math.max(0, Number(count) || 0);
  }

  function decrementUnread(by = 1) {
    unreadCount.value = Math.max(0, unreadCount.value - by);
  }

  function reset() {
    unreadCount.value = 0;
  }

  return {
    unreadCount,
    setUnreadCount,
    decrementUnread,
    reset,
  };
});

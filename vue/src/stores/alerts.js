import { ref } from 'vue';
import { defineStore } from 'pinia';
import { alertsApi } from '@/api/alerts';

export const useAlertsStore = defineStore('alerts', () => {
  const unreadCount = ref(0);

  async function fetchUnreadCount(options = {}) {
    const res = await alertsApi.list({ per_page: 1 }, options);
    if (typeof res?.meta?.unread_count === 'number') {
      setUnreadCount(res.meta.unread_count);
    }
    return unreadCount.value;
  }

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
    fetchUnreadCount,
    setUnreadCount,
    decrementUnread,
    reset,
  };
});

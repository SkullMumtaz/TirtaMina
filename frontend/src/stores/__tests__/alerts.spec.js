import { beforeEach, describe, expect, it } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { useAlertsStore } from '../alerts';

describe('useAlertsStore', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
  });

  it('sets and clamps unread count safely at zero', () => {
    const store = useAlertsStore();

    store.setUnreadCount(4);
    expect(store.unreadCount).toBe(4);

    store.decrementUnread(1);
    expect(store.unreadCount).toBe(3);

    store.decrementUnread(10);
    expect(store.unreadCount).toBe(0);

    store.setUnreadCount(-5);
    expect(store.unreadCount).toBe(0);
  });
});

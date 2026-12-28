import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { useAlertsStore } from '../alerts';

const mockAlertsApi = vi.hoisted(() => ({
  list: vi.fn(),
}));

vi.mock('@/api/alerts', () => ({
  alertsApi: mockAlertsApi,
}));

describe('useAlertsStore', () => {
  beforeEach(() => {
    mockAlertsApi.list.mockReset();
    setActivePinia(createPinia());
  });

  it('loads the unread total across accessible ponds', async () => {
    mockAlertsApi.list.mockResolvedValueOnce({ meta: { unread_count: 7 }, data: [] });
    const store = useAlertsStore();

    await expect(store.fetchUnreadCount()).resolves.toBe(7);

    expect(mockAlertsApi.list).toHaveBeenCalledWith({ per_page: 1 }, {});
    expect(store.unreadCount).toBe(7);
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

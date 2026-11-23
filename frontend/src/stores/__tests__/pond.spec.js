import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { usePondStore } from '../pond';
import { useAlertsStore } from '../alerts';

const mockPondsApi = vi.hoisted(() => ({
  list: vi.fn(),
  getLatest: vi.fn(),
}));

vi.mock('@/api/ponds', () => ({
  pondsApi: mockPondsApi,
}));

describe('usePondStore', () => {
  beforeEach(() => {
    localStorage.clear();
    setActivePinia(createPinia());
  });

  it('fetches ponds and defaults selection to first pond when none saved', async () => {
    mockPondsApi.list.mockResolvedValueOnce({
      data: [
        { id: 10, name: 'Kolam Nila 1', grams_per_second: null },
        { id: 20, name: 'Kolam Gurami 1', grams_per_second: null },
      ],
    });

    const store = usePondStore();
    await store.fetchPonds();

    expect(store.ponds).toHaveLength(2);
    expect(store.selectedPond?.id).toBe(10);
    expect(localStorage.getItem('tm_pond_id')).toBe('10');
  });

  it('persists pond selection and syncs unread alert count on fetchLatest', async () => {
    mockPondsApi.list.mockResolvedValueOnce({
      data: [
        { id: 1, name: 'Kolam Nila 1' },
        { id: 2, name: 'Kolam Gurami 1' },
      ],
    });

    const pondStore = usePondStore();
    const alertsStore = useAlertsStore();
    await pondStore.fetchPonds();

    pondStore.selectPond(2);
    expect(pondStore.selectedPond?.id).toBe(2);
    expect(localStorage.getItem('tm_pond_id')).toBe('2');

    mockPondsApi.getLatest.mockResolvedValueOnce({
      pond: { id: 2, name: 'Kolam Gurami 1', grams_per_second: null },
      reading: { ph: 7.1 },
      unread_alerts_count: 5,
    });

    await pondStore.fetchLatest(2);
    expect(pondStore.latest?.reading.ph).toBe(7.1);
    expect(alertsStore.unreadCount).toBe(5);
  });

  it('updates pond metadata in both ponds list and latest state', async () => {
    mockPondsApi.list.mockResolvedValueOnce({
      data: [{ id: 1, name: 'Kolam Nila 1', grams_per_second: null }],
    });
    mockPondsApi.getLatest.mockResolvedValueOnce({
      pond: { id: 1, name: 'Kolam Nila 1', grams_per_second: null },
      unread_alerts_count: 0,
    });

    const store = usePondStore();
    await store.fetchPonds();
    await store.fetchLatest(1);

    store.updatePondData({ id: 1, grams_per_second: 12.5, calibrated_at: '2026-11-16T08:00:00Z' });

    expect(store.ponds[0].grams_per_second).toBe(12.5);
    expect(store.latest.pond.grams_per_second).toBe(12.5);
  });
});

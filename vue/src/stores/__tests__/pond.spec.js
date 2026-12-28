import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { usePondStore } from '../pond';
import { useAlertsStore } from '../alerts';

const mockPondsApi = vi.hoisted(() => ({
  list: vi.fn(),
  getLatest: vi.fn(),
  remove: vi.fn(),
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

  it('persists pond selection without replacing the global unread count with one pond count', async () => {
    mockPondsApi.list.mockResolvedValueOnce({
      data: [
        { id: 1, name: 'Kolam Nila 1' },
        { id: 2, name: 'Kolam Gurami 1' },
      ],
    });

    const pondStore = usePondStore();
    const alertsStore = useAlertsStore();
    alertsStore.setUnreadCount(8);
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
    expect(alertsStore.unreadCount).toBe(8);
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

  it('clears selectedPondId, latest, and localStorage on reset and empty fetchPonds', async () => {
    mockPondsApi.list.mockResolvedValueOnce({
      data: [{ id: 7, name: 'Kolam Nila 1' }],
    });
    mockPondsApi.getLatest.mockResolvedValueOnce({
      pond: { id: 7, name: 'Kolam Nila 1' },
      unread_alerts_count: 2,
    });

    const store = usePondStore();
    await store.fetchPonds();
    await store.fetchLatest(7);
    expect(store.selectedPondId).toBe(7);
    expect(localStorage.getItem('tm_pond_id')).toBe('7');

    store.reset();
    expect(store.ponds).toEqual([]);
    expect(store.selectedPondId).toBeNull();
    expect(store.latest).toBeNull();
    expect(localStorage.getItem('tm_pond_id')).toBeNull();

    store.selectPond(7);
    store.latest = { pond: { id: 7 } };
    mockPondsApi.list.mockResolvedValueOnce({ data: [] });
    await store.fetchPonds();
    expect(store.selectedPondId).toBeNull();
    expect(store.latest).toBeNull();
    expect(localStorage.getItem('tm_pond_id')).toBeNull();
  });

  it('deletes active pond and switches to remaining pond or clears state when none remain', async () => {
    mockPondsApi.list.mockResolvedValueOnce({
      data: [
        { id: 1, name: 'Nila 1' },
        { id: 2, name: 'Gurami 1' },
      ],
    });
    mockPondsApi.remove.mockResolvedValue({ message: 'Kolam berhasil dihapus.' });

    const store = usePondStore();
    await store.fetchPonds();
    expect(store.selectedPondId).toBe(1);

    await store.deletePond(1);
    expect(mockPondsApi.remove).toHaveBeenCalledWith(1);
    expect(store.ponds).toEqual([{ id: 2, name: 'Gurami 1' }]);
    expect(store.selectedPondId).toBe(2);
    expect(localStorage.getItem('tm_pond_id')).toBe('2');

    await store.deletePond(2);
    expect(store.ponds).toEqual([]);
    expect(store.selectedPondId).toBeNull();
    expect(store.latest).toBeNull();
    expect(localStorage.getItem('tm_pond_id')).toBeNull();
  });
});

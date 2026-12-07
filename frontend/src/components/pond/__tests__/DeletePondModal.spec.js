import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import DeletePondModal from '../DeletePondModal.vue';
import { usePondStore } from '@/stores/pond';
import { useToast } from '@/composables/useToast';

const mockPondsApi = vi.hoisted(() => ({
  list: vi.fn(),
  getLatest: vi.fn(),
  remove: vi.fn(),
}));

vi.mock('@/api/ponds', () => ({
  pondsApi: mockPondsApi,
}));

describe('DeletePondModal', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    localStorage.clear();
    vi.resetAllMocks();
    const { toasts, dismiss } = useToast();
    toasts.value.forEach((t) => dismiss(t.id));
  });

  const pond = { id: 1, name: 'Nila 1' };

  const mountModal = () =>
    mount(DeletePondModal, {
      props: { open: true, pond },
      global: {
        stubs: {
          Teleport: true,
        },
      },
    });

  it('requires exact pond name to enable delete button and deletes on confirm', async () => {
    mockPondsApi.list.mockResolvedValueOnce({
      data: [
        { id: 1, name: 'Nila 1' },
        { id: 2, name: 'Gurami 1' },
      ],
    });
    mockPondsApi.remove.mockResolvedValueOnce({ message: 'Kolam berhasil dihapus.' });

    const pondStore = usePondStore();
    await pondStore.fetchPonds();

    const wrapper = mountModal();

    expect(wrapper.text()).toContain('Hapus Kolam Nila 1?');
    expect(wrapper.text()).toContain(
      'Kolam, perangkat yang terhubung, dan seluruh data sensor serta riwayatnya akan dihapus permanen. Tindakan ini tidak bisa dibatalkan.',
    );

    const deleteBtn = wrapper.findAll('button').find((b) => b.text().includes('Hapus Permanen'));
    expect(deleteBtn.attributes('disabled')).toBeDefined();

    await wrapper.find('#delete-pond-confirm-input').setValue('nila 1');
    expect(deleteBtn.attributes('disabled')).toBeDefined();

    await wrapper.find('#delete-pond-confirm-input').setValue('Nila 1');
    await flushPromises();
    const enabledDeleteBtn = wrapper.findAll('button').find((b) => b.text().includes('Hapus Permanen'));
    expect(enabledDeleteBtn.attributes('disabled')).toBeUndefined();

    await enabledDeleteBtn.trigger('click');
    await flushPromises();

    expect(mockPondsApi.remove).toHaveBeenCalledWith(1);
    expect(pondStore.ponds).toEqual([{ id: 2, name: 'Gurami 1' }]);
    expect(pondStore.selectedPondId).toBe(2);
    expect(wrapper.emitted('deleted')).toEqual([[1]]);
    expect(wrapper.emitted('close')).toBeTruthy();

    const { toasts } = useToast();
    expect(toasts.value.some((t) => t.type === 'success' && t.message === 'Kolam berhasil dihapus')).toBe(true);
  });

  it('keeps modal open and shows error toast when delete fails', async () => {
    mockPondsApi.remove.mockRejectedValueOnce({ message: 'Tidak memiliki akses menghapus kolam.' });

    const wrapper = mountModal();
    await wrapper.find('#delete-pond-confirm-input').setValue('Nila 1');

    const deleteBtn = wrapper.findAll('button').find((b) => b.text().includes('Hapus Permanen'));
    await deleteBtn.trigger('click');
    await flushPromises();

    expect(wrapper.emitted('close')).toBeFalsy();
    const { toasts } = useToast();
    expect(toasts.value.some((t) => t.type === 'error' && t.message.includes('Tidak memiliki akses'))).toBe(true);
  });
});

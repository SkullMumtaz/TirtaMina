import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { usePondStore } from '@/stores/pond';
import AddPondModal from '../AddPondModal.vue';

const mockPondsApi = vi.hoisted(() => ({
  list: vi.fn(),
  getLatest: vi.fn(),
  create: vi.fn(),
}));

const mockSpeciesApi = vi.hoisted(() => ({
  list: vi.fn(),
}));

vi.mock('@/api/ponds', () => ({
  pondsApi: mockPondsApi,
}));

vi.mock('@/api/settings', () => ({
  speciesApi: mockSpeciesApi,
}));

describe('AddPondModal', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    localStorage.clear();
    vi.resetAllMocks();
    mockPondsApi.list.mockResolvedValue({
      data: [{ id: 10, name: 'Kolam Baru', species_id: 1 }],
    });
  });

  const speciesList = [
    { id: 1, slug: 'nila', name: 'Nila', is_verified: false },
    { id: 2, slug: 'gurami', name: 'Gurami', is_verified: false },
  ];

  const mountModal = () =>
    mount(AddPondModal, {
      props: { open: true, speciesList },
      global: {
        stubs: {
          Teleport: true,
        },
      },
    });

  it('renders pond detail form directly without device verification step', () => {
    const wrapper = mountModal();

    expect(wrapper.text()).toContain('Tambah Kolam');
    expect(wrapper.text()).not.toContain('Verifikasi Perangkat');
    expect(wrapper.find('#claim-device-code').exists()).toBe(false);
    expect(wrapper.find('#claim-code').exists()).toBe(false);
    expect(wrapper.find('#new-pond-name').exists()).toBe(true);
    expect(wrapper.find('#new-pond-species').exists()).toBe(true);
  });

  it('creates pond directly on submit and closes modal', async () => {
    mockPondsApi.create.mockResolvedValueOnce({
      data: { id: 10, name: 'Kolam Baru', species_id: 2 },
      pond: { id: 10, name: 'Kolam Baru', species_id: 2 },
    });

    const wrapper = mountModal();

    await wrapper.find('#new-pond-name').setValue('Kolam Baru');
    await wrapper.find('#new-pond-species').setValue('2');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(mockPondsApi.create).toHaveBeenCalledWith({
      name: 'Kolam Baru',
      species_id: 2,
    });
    expect(mockPondsApi.list).toHaveBeenCalledTimes(1);
    expect(wrapper.emitted('created')[0][0]).toEqual({
      pond: { id: 10, name: 'Kolam Baru', species_id: 2 },
      isFirstPond: true,
    });
    expect(wrapper.emitted('close')).toBeTruthy();
  });

  it('emits isFirstPond false when user already has ponds', async () => {
    const pondStore = usePondStore();
    pondStore.ponds = [{ id: 1, name: 'Kolam Lama', species_id: 1 }];

    mockPondsApi.create.mockResolvedValueOnce({
      data: { id: 11, name: 'Kolam Kedua', species_id: 1 },
      pond: { id: 11, name: 'Kolam Kedua', species_id: 1 },
    });
    mockPondsApi.list.mockResolvedValueOnce({
      data: [
        { id: 1, name: 'Kolam Lama', species_id: 1 },
        { id: 11, name: 'Kolam Kedua', species_id: 1 },
      ],
    });

    const wrapper = mountModal();

    await wrapper.find('#new-pond-name').setValue('Kolam Kedua');
    await wrapper.find('#new-pond-species').setValue('1');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(wrapper.emitted('created')[0][0]).toEqual({
      pond: { id: 11, name: 'Kolam Kedua', species_id: 1 },
      isFirstPond: false,
    });
  });

  it('shows Indonesian error and stays open when pond creation fails', async () => {
    mockPondsApi.create.mockRejectedValueOnce({
      message: 'Gagal membuat kolam.',
    });

    const wrapper = mountModal();

    await wrapper.find('#new-pond-name').setValue('Kolam Gagal');
    await wrapper.find('#new-pond-species').setValue('1');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(wrapper.text()).toContain('Gagal membuat kolam.');
    expect(wrapper.emitted('close')).toBeFalsy();
  });
});

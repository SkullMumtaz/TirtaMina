import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import AddPondModal from '../AddPondModal.vue';

const mockPondsApi = vi.hoisted(() => ({
  list: vi.fn(),
  getLatest: vi.fn(),
  verifyDevice: vi.fn(),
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
    vi.clearAllMocks();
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

  it('shows Indonesian error when device verification fails', async () => {
    mockPondsApi.verifyDevice.mockRejectedValueOnce({
      message: 'Perangkat sedang offline atau belum mengirim sinyal dalam 60 detik terakhir.',
    });

    const wrapper = mountModal();

    await wrapper.find('#claim-device-code').setValue('tm-01');
    await wrapper.find('#claim-code').setValue('ABCD1234');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(mockPondsApi.verifyDevice).toHaveBeenCalledWith({
      device_code: 'tm-01',
      claim_code: 'ABCD1234',
    });
    expect(wrapper.text()).toContain('Tidak Terhubung');
    expect(wrapper.text()).toContain('Perangkat sedang offline');
  });

  it('completes 2-step verification and pond creation flow and reveals one-time token', async () => {
    mockPondsApi.verifyDevice.mockResolvedValueOnce({
      ok: true,
      message: 'Perangkat terhubung dan siap diklaim.',
      device: {
        device_code: 'tm-02',
        name: 'ESP32 Kolam 2',
        is_online: true,
      },
    });

    mockPondsApi.create.mockResolvedValueOnce({
      data: { id: 10, name: 'Kolam Baru', species_id: 1 },
      pond: { id: 10, name: 'Kolam Baru', species_id: 1 },
      device_token: 'one-time-token-xyz',
    });

    const wrapper = mountModal();

    // Step 1: Verify
    await wrapper.find('#claim-device-code').setValue('tm-02');
    await wrapper.find('#claim-code').setValue('CLAIM999');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(wrapper.text()).toContain('Terhubung');
    expect(wrapper.text()).toContain('Perangkat terhubung dan siap diklaim.');

    const nextBtn = wrapper.findAll('button').find((b) => b.text().includes('Lanjut ke Detail Kolam'));
    expect(nextBtn).toBeTruthy();
    await nextBtn.trigger('click');

    // Step 2: Pond name + species
    await wrapper.find('#new-pond-name').setValue('Kolam Baru');
    await wrapper.find('#new-pond-species').setValue('1');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(mockPondsApi.create).toHaveBeenCalledWith({
      device_code: 'tm-02',
      claim_code: 'CLAIM999',
      name: 'Kolam Baru',
      species_id: 1,
    });
    expect(mockPondsApi.list).toHaveBeenCalledTimes(1);
    expect(wrapper.emitted('created')).toBeTruthy();
    expect(wrapper.text()).toContain('one-time-token-xyz');
  });
});

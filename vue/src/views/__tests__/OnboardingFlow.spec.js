import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createMemoryHistory, createRouter } from 'vue-router';
import { usePondStore } from '@/stores/pond';
import DashboardView from '../DashboardView.vue';
import PondView from '../PondView.vue';
import HistoryView from '../HistoryView.vue';
import ControlView from '../ControlView.vue';

const mockPondsApi = vi.hoisted(() => ({
  list: vi.fn(),
  create: vi.fn(),
  getLatest: vi.fn(),
  getReadings: vi.fn(),
}));

const mockSpeciesApi = vi.hoisted(() => ({
  list: vi.fn(),
}));

const mockAlertsApi = vi.hoisted(() => ({
  list: vi.fn(),
}));

vi.mock('@/api/ponds', () => ({
  pondsApi: mockPondsApi,
}));

vi.mock('@/api/settings', () => ({
  speciesApi: mockSpeciesApi,
}));

vi.mock('@/api/alerts', () => ({
  alertsApi: mockAlertsApi,
}));

function makeRouter(initialPath = '/') {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/', component: DashboardView },
      { path: '/kolam', component: PondView },
      { path: '/riwayat', component: HistoryView },
      { path: '/kontrol', component: { template: '<div>Kontrol</div>' } },
      { path: '/pakan', component: { template: '<div>Pakan</div>' } },
      { path: '/pengaturan', component: { template: '<div>Pengaturan</div>' } },
      { path: '/notifikasi', component: { template: '<div>Notifikasi</div>' } },
    ],
  });
  router.push(initialPath);
  return router;
}

describe('Self-service zero-pond empty states and first-pond onboarding', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    localStorage.clear();
    vi.resetAllMocks();
    mockSpeciesApi.list.mockResolvedValue({
      data: [{ id: 1, slug: 'nila', name: 'Nila', is_verified: false }],
    });
  });

  it('shows Tambah Kolam CTA on DashboardView when user has 0 ponds and opens AddPondModal', async () => {
    const router = makeRouter('/');
    await router.isReady();

    const wrapper = mount(DashboardView, {
      global: {
        plugins: [router],
        stubs: {
          Teleport: true,
        },
      },
    });

    await flushPromises();

    expect(wrapper.text()).toContain('Belum ada kolam');
    expect(wrapper.text()).toContain('Tambah Kolam');
    expect(wrapper.text()).not.toContain('Hubungi admin');

    const ctaBtn = wrapper.findAll('button').find((b) => b.text().includes('Tambah Kolam'));
    expect(ctaBtn).toBeTruthy();
    await ctaBtn.trigger('click');
    await flushPromises();

    expect(wrapper.find('#new-pond-name').exists()).toBe(true);
    expect(wrapper.find('#new-pond-species').exists()).toBe(true);
  });

  it('shows Tambah Kolam CTA on PondWorkspaceShell and HistoryView when user has 0 ponds', async () => {
    const router = makeRouter('/riwayat');
    await router.isReady();

    const historyWrapper = mount(HistoryView, {
      global: {
        plugins: [router],
        stubs: {
          Teleport: true,
        },
      },
    });
    await flushPromises();

    expect(historyWrapper.text()).toContain('Belum ada kolam');
    expect(historyWrapper.text()).toContain('Tambah Kolam');
    expect(historyWrapper.text()).not.toContain('Hubungi administrator');

    const controlWrapper = mount(ControlView, {
      global: {
        plugins: [router],
        stubs: {
          Teleport: true,
        },
      },
    });
    await flushPromises();

    expect(controlWrapper.text()).toContain('Belum ada kolam');
    expect(controlWrapper.text()).toContain('Tambah Kolam');
    expect(controlWrapper.text()).not.toContain('Hubungi administrator');
  });

  it('redirects to Dashboard (/) after creating the first pond from PondView', async () => {
    const router = makeRouter('/kolam');
    await router.isReady();
    const pushSpy = vi.spyOn(router, 'push');

    mockPondsApi.create.mockResolvedValueOnce({
      data: { id: 42, name: 'Kolam Pertama', species_id: 1 },
      pond: { id: 42, name: 'Kolam Pertama', species_id: 1 },
    });
    mockPondsApi.list.mockResolvedValueOnce({
      data: [{ id: 42, name: 'Kolam Pertama', species_id: 1 }],
    });
    mockPondsApi.getLatest.mockResolvedValue({
      pond: { id: 42, name: 'Kolam Pertama', species_id: 1 },
      reading: null,
      statuses: {},
      thresholds: {},
      actuators: {},
      device: null,
      unread_alerts_count: 0,
    });
    mockPondsApi.getReadings.mockResolvedValue({ data: [] });

    const pondStore = usePondStore();
    expect(pondStore.ponds).toHaveLength(0);

    const wrapper = mount(PondView, {
      global: {
        plugins: [router],
        stubs: {
          Teleport: true,
        },
      },
    });
    await flushPromises();

    const ctaBtn = wrapper.findAll('button').find((b) => b.text().includes('Tambah Kolam'));
    await ctaBtn.trigger('click');
    await flushPromises();

    await wrapper.find('#new-pond-name').setValue('Kolam Pertama');
    await wrapper.find('form').trigger('submit');
    await flushPromises();

    expect(mockPondsApi.create).toHaveBeenCalledWith({
      name: 'Kolam Pertama',
      species_id: 1,
    });
    expect(pushSpy).toHaveBeenCalledWith('/');
  });
});

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { createMemoryHistory, createRouter } from 'vue-router';
import App from '@/App.vue';
import AuthCallbackView from '../AuthCallbackView.vue';
import LoginView from '../LoginView.vue';

const mockHttp = vi.hoisted(() => ({
  get: vi.fn(),
  post: vi.fn(),
  baseUrl: '/api/v1',
}));

const mockPondsApi = vi.hoisted(() => ({
  list: vi.fn(),
  getLatest: vi.fn(),
}));

vi.mock('@/api/http', () => ({
  http: mockHttp,
  getStoredToken: () => null,
  setStoredToken: vi.fn(),
  setUnauthorizedHandler: vi.fn(),
}));

vi.mock('@/api/ponds', () => ({
  pondsApi: mockPondsApi,
}));

function buildTestRouter() {
  return createRouter({
    history: createMemoryHistory(),
    routes: [
      {
        path: '/login',
        name: 'login',
        component: LoginView,
        meta: { title: 'Masuk', layout: 'guest', guestOnly: true },
      },
      {
        path: '/auth/callback',
        name: 'auth-callback',
        component: AuthCallbackView,
        meta: { title: 'Autentikasi Google', layout: 'guest', guestOnly: true },
      },
      {
        path: '/',
        name: 'dashboard',
        component: { template: '<div>Dashboard</div>' },
        meta: { title: 'Dashboard', requiresAuth: true },
      },
    ],
  });
}

describe('AuthCallbackView unauthenticated boot (QA-01)', () => {
  beforeEach(() => {
    setActivePinia(createPinia());
    localStorage.clear();
  });

  it('does not mount AppShell or fetch ponds when unauthenticated on /auth/callback?error=not_invited', async () => {
    const router = buildTestRouter();
    await router.push('/auth/callback?error=not_invited');
    await router.isReady();

    const wrapper = mount(App, {
      global: {
        plugins: [createPinia(), router],
      },
    });

    await flushPromises();

    expect(mockPondsApi.list).not.toHaveBeenCalled();
    expect(router.currentRoute.value.fullPath).toBe('/auth/callback?error=not_invited');
    expect(wrapper.text()).toContain('Akun Belum Terdaftar');
    expect(wrapper.text()).toContain('Kembali ke Halaman Masuk');
  });

  it('shows expired_code error on /auth/callback when Google code exchange fails with 401', async () => {
    mockHttp.post.mockRejectedValueOnce({ status: 401, message: 'Kode masuk Google tidak valid atau telah kedaluwarsa.' });

    const router = buildTestRouter();
    await router.push('/auth/callback?code=invalid-test-code-123456');
    await router.isReady();

    const wrapper = mount(App, {
      global: {
        plugins: [createPinia(), router],
      },
    });

    await flushPromises();

    expect(mockPondsApi.list).not.toHaveBeenCalled();
    expect(router.currentRoute.value.path).toBe('/auth/callback');
    expect(wrapper.text()).toContain('Kode Masuk Kedaluwarsa');
    expect(wrapper.text()).toContain('Kembali ke Halaman Masuk');
  });
});

import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { useAuthStore } from '../auth';

const mockHttp = vi.hoisted(() => ({
  post: vi.fn(),
  get: vi.fn(),
}));

const mockSetStoredToken = vi.hoisted(() => vi.fn());
const mockGetStoredToken = vi.hoisted(() => vi.fn(() => null));

vi.mock('@/api/http', () => ({
  http: mockHttp,
  setStoredToken: mockSetStoredToken,
  getStoredToken: mockGetStoredToken,
}));

describe('useAuthStore', () => {
  beforeEach(() => {
    mockGetStoredToken.mockReturnValue(null);
    setActivePinia(createPinia());
  });

  it('logs in, stores token and user, and computes admin/auth flags', async () => {
    const adminUser = { id: 1, name: 'Admin', email: 'admin@tirtamina.local', role: 'admin' };
    mockHttp.post.mockResolvedValueOnce({ token: 'secret-token', user: adminUser });

    const auth = useAuthStore();
    expect(auth.isAuthenticated).toBe(false);
    expect(auth.isAdmin).toBe(false);

    const user = await auth.login({ email: 'admin@tirtamina.local', password: 'password1234' });

    expect(user).toEqual(adminUser);
    expect(auth.token).toBe('secret-token');
    expect(auth.isAuthenticated).toBe(true);
    expect(auth.isAdmin).toBe(true);
    expect(auth.hydrated).toBe(true);
    expect(mockSetStoredToken).toHaveBeenCalledWith('secret-token');
  });

  it('hydrates user from fetchMe when token exists and clears session on failure', async () => {
    mockGetStoredToken.mockReturnValue('existing-token');
    setActivePinia(createPinia());
    const auth = useAuthStore();

    mockHttp.get.mockResolvedValueOnce({
      user: { id: 2, name: 'Operator', email: 'op@tirtamina.local', role: 'operator' },
    });

    const user = await auth.fetchMe();
    expect(user.role).toBe('operator');
    expect(auth.isAdmin).toBe(false);
    expect(auth.isAuthenticated).toBe(true);
    expect(auth.hydrated).toBe(true);

    mockHttp.get.mockRejectedValueOnce(new Error('Unauthorized'));
    const failed = await auth.fetchMe();
    expect(failed).toBeNull();
    expect(auth.token).toBeNull();
    expect(auth.isAuthenticated).toBe(false);
    expect(mockSetStoredToken).toHaveBeenCalledWith(null);
  });

  it('logs out and clears session even if API logout fails', async () => {
    mockGetStoredToken.mockReturnValue('tok');
    setActivePinia(createPinia());
    const auth = useAuthStore();
    auth.user = { id: 1, role: 'admin' };
    mockHttp.post.mockRejectedValueOnce(new Error('Network error'));

    await auth.logout();

    expect(auth.token).toBeNull();
    expect(auth.user).toBeNull();
    expect(auth.isAuthenticated).toBe(false);
    expect(mockSetStoredToken).toHaveBeenCalledWith(null);
  });
});

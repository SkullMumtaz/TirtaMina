import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createPinia, setActivePinia } from 'pinia';
import { useAuthStore } from '../auth';
import { usePondStore } from '../pond';
import { useAlertsStore } from '../alerts';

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
    vi.clearAllMocks();
    mockHttp.post.mockReset();
    mockHttp.get.mockReset();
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

  it('resets pond and alert stores on logout and subsequent login (QA-02)', async () => {
    const auth = useAuthStore();
    const pondStore = usePondStore();
    const alertsStore = useAlertsStore();

    pondStore.ponds = [{ id: 1, name: 'Kolam Nila 1' }];
    pondStore.selectPond(1);
    pondStore.latest = { pond: { id: 1 } };
    alertsStore.setUnreadCount(3);

    mockHttp.post.mockResolvedValueOnce({ message: 'ok' });
    await auth.logout();

    expect(pondStore.ponds).toEqual([]);
    expect(pondStore.selectedPondId).toBeNull();
    expect(pondStore.latest).toBeNull();
    expect(alertsStore.unreadCount).toBe(0);

    pondStore.ponds = [{ id: 99, name: 'Stale' }];
    alertsStore.setUnreadCount(4);
    mockHttp.post.mockResolvedValueOnce({
      token: 'new-token',
      user: { id: 4, name: 'Op Zero', email: 'zero@tirtamina.local', role: 'operator' },
    });

    await auth.login({ email: 'zero@tirtamina.local', password: 'password1234' });
    expect(pondStore.ponds).toEqual([]);
    expect(alertsStore.unreadCount).toBe(0);
  });

  it('registers a new operator account, stores token and user, and resets stores', async () => {
    const newUser = { id: 9, name: 'Petambak Baru', email: 'baru@example.com', role: 'operator' };
    mockHttp.post.mockResolvedValueOnce({ token: 'reg-token', user: newUser });

    const auth = useAuthStore();
    const pondStore = usePondStore();
    pondStore.ponds = [{ id: 1, name: 'Old Pond' }];

    const user = await auth.register({
      name: 'Petambak Baru',
      email: 'baru@example.com',
      password: 'password123',
      password_confirmation: 'password123',
    });

    expect(mockHttp.post).toHaveBeenCalledWith(
      '/auth/register',
      {
        name: 'Petambak Baru',
        email: 'baru@example.com',
        password: 'password123',
        password_confirmation: 'password123',
        device_name: 'tirta-mina-web',
      },
      { skipAuthRedirect: true },
    );
    expect(user).toEqual(newUser);
    expect(auth.token).toBe('reg-token');
    expect(auth.isAuthenticated).toBe(true);
    expect(auth.isAdmin).toBe(false);
    expect(pondStore.ponds).toEqual([]);
    expect(mockSetStoredToken).toHaveBeenCalledWith('reg-token');
  });
});

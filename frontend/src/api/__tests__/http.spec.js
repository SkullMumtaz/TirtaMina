import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { ApiError, getStoredToken, http, setStoredToken, setUnauthorizedHandler } from '../http';

describe('http client 401 handling', () => {
  beforeEach(() => {
    localStorage.clear();
    setUnauthorizedHandler(null);
  });

  afterEach(() => {
    vi.unstubAllGlobals();
    setUnauthorizedHandler(null);
    localStorage.clear();
  });

  it('clears stored token and invokes unauthorized handler on 401', async () => {
    setStoredToken('expired-token');
    const onUnauthorized = vi.fn();
    setUnauthorizedHandler(onUnauthorized);

    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue(
        new Response(JSON.stringify({ message: 'Unauthenticated.' }), {
          status: 401,
          headers: { 'Content-Type': 'application/json' },
        }),
      ),
    );

    await expect(http.get('/ponds')).rejects.toMatchObject({
      name: 'ApiError',
      status: 401,
    });

    expect(getStoredToken()).toBeNull();
    expect(onUnauthorized).toHaveBeenCalledTimes(1);
  });

  it('clears stored token on 401 without calling unauthorized handler when skipAuthRedirect is true', async () => {
    setStoredToken('expired-token');
    const onUnauthorized = vi.fn();
    setUnauthorizedHandler(onUnauthorized);

    vi.stubGlobal(
      'fetch',
      vi.fn().mockResolvedValue(
        new Response(JSON.stringify({ message: 'Unauthenticated.' }), {
          status: 401,
          headers: { 'Content-Type': 'application/json' },
        }),
      ),
    );

    await expect(http.get('/auth/me', { skipAuthRedirect: true })).rejects.toBeInstanceOf(ApiError);

    expect(getStoredToken()).toBeNull();
    expect(onUnauthorized).not.toHaveBeenCalled();
  });
});

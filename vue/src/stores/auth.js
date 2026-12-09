import { computed, ref } from 'vue';
import { defineStore } from 'pinia';
import { getStoredToken, http, setStoredToken } from '@/api/http';
import { usePondStore } from './pond';
import { useAlertsStore } from './alerts';
import { useCommandRunner } from '@/composables/useCommandRunner';

export const useAuthStore = defineStore('auth', () => {
  const user = ref(null);
  const token = ref(getStoredToken());
  const hydrated = ref(false);
  const loading = ref(false);

  const isAuthenticated = computed(() => Boolean(token.value && user.value));
  const isAdmin = computed(() => user.value?.role === 'admin');
  const googleRedirectUrl = `${http.baseUrl}/auth/google/redirect`;

  function resetClientStores() {
    usePondStore().reset();
    useAlertsStore().reset();
    useCommandRunner().clearForPond(null);
  }

  async function login({ email, password }) {
    loading.value = true;
    try {
      const data = await http.post(
        '/auth/login',
        { email, password, device_name: 'tirta-mina-web' },
        { skipAuthRedirect: true },
      );
      resetClientStores();
      token.value = data.token;
      user.value = data.user;
      hydrated.value = true;
      setStoredToken(data.token);
      return data.user;
    } finally {
      loading.value = false;
    }
  }

  async function register({ name, email, password, password_confirmation }) {
    loading.value = true;
    try {
      const data = await http.post(
        '/auth/register',
        { name, email, password, password_confirmation, device_name: 'tirta-mina-web' },
        { skipAuthRedirect: true },
      );
      resetClientStores();
      token.value = data.token;
      user.value = data.user;
      hydrated.value = true;
      setStoredToken(data.token);
      return data.user;
    } finally {
      loading.value = false;
    }
  }

  async function exchangeGoogleCode(code) {
    loading.value = true;
    try {
      const data = await http.post(
        '/auth/google/exchange',
        { code, device_name: 'tirta-mina-web' },
        { skipAuthRedirect: true },
      );
      resetClientStores();
      token.value = data.token;
      user.value = data.user;
      hydrated.value = true;
      setStoredToken(data.token);
      return data.user;
    } finally {
      loading.value = false;
    }
  }

  async function fetchMe() {
    if (!token.value) {
      hydrated.value = true;
      user.value = null;
      return null;
    }

    try {
      const data = await http.get('/auth/me', { skipAuthRedirect: true });
      user.value = data.user;
      return data.user;
    } catch {
      clearSession();
      return null;
    } finally {
      hydrated.value = true;
    }
  }

  async function logout() {
    try {
      if (token.value) {
        await http.post('/auth/logout', undefined, { skipAuthRedirect: true });
      }
    } catch {
      // ignore network error during logout
    } finally {
      clearSession();
    }
  }

  function clearSession() {
    token.value = null;
    user.value = null;
    hydrated.value = true;
    setStoredToken(null);
    resetClientStores();
  }

  return {
    user,
    token,
    hydrated,
    loading,
    isAuthenticated,
    isAdmin,
    googleRedirectUrl,
    login,
    register,
    exchangeGoogleCode,
    fetchMe,
    logout,
    clearSession,
  };
});

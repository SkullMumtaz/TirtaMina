import '@fontsource/plus-jakarta-sans/400.css';
import '@fontsource/plus-jakarta-sans/500.css';
import '@fontsource/plus-jakarta-sans/600.css';
import '@fontsource/plus-jakarta-sans/700.css';
import './assets/main.css';

import { createApp } from 'vue';
import { createPinia } from 'pinia';
import App from './App.vue';
import router from './router';
import { setUnauthorizedHandler } from './api/http';
import { useAuthStore } from './stores/auth';

const app = createApp(App);
const pinia = createPinia();

app.use(pinia);
app.use(router);

setUnauthorizedHandler(() => {
  const auth = useAuthStore(pinia);
  auth.clearSession();
  const currentRoute = router.currentRoute.value;
  if (
    !currentRoute.meta?.guestOnly &&
    currentRoute.path !== '/login' &&
    currentRoute.path !== '/auth/callback'
  ) {
    router.replace({ path: '/login', query: { expired: '1' } });
  }
});

app.mount('#app');

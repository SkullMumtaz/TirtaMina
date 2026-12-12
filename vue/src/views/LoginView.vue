<script setup>
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import { extractApiError } from '@/composables/useCommandRunner';
import AppButton from '@/components/ui/AppButton.vue';
import AppIcon from '@/components/ui/AppIcon.vue';

const router = useRouter();
const route = useRoute();
const auth = useAuthStore();

const mode = ref('login');
const name = ref('');
const email = ref('');
const password = ref('');
const passwordConfirmation = ref('');
const showPassword = ref(false);
const errorMessage = ref('');

const sessionExpired = computed(() => route.query.expired === '1');
const isRegister = computed(() => mode.value === 'register');

const OAUTH_ERROR_MESSAGES = {
  not_invited:
    'Akun Google Anda belum terdaftar. Silakan daftar akun baru atau coba masuk kembali.',
  google_failed:
    'Gagal masuk dengan Google. Pastikan email Google terverifikasi dan coba lagi.',
  expired_code:
    'Kode autentikasi Google telah kedaluwarsa atau sudah digunakan. Silakan coba lagi.',
};

const oauthErrorMessage = computed(() => {
  const errKey = typeof route.query.error === 'string' ? route.query.error : '';
  return OAUTH_ERROR_MESSAGES[errKey] || '';
});

const displayedError = computed(() => errorMessage.value || oauthErrorMessage.value);

function switchMode(nextMode) {
  mode.value = nextMode;
  errorMessage.value = '';
}

function handleGoogleLogin() {
  window.location.href = auth.googleRedirectUrl;
}

async function handleSubmit() {
  errorMessage.value = '';
  try {
    if (isRegister.value) {
      const trimmedName = name.value.trim();
      if (!trimmedName) {
        errorMessage.value = 'Nama lengkap wajib diisi.';
        return;
      }
      if (password.value.length < 8) {
        errorMessage.value = 'Kata sandi minimal 8 karakter.';
        return;
      }
      if (password.value !== passwordConfirmation.value) {
        errorMessage.value = 'Konfirmasi kata sandi tidak cocok.';
        return;
      }
      await auth.register({
        name: trimmedName,
        email: email.value.trim(),
        password: password.value,
        password_confirmation: passwordConfirmation.value,
      });
      router.replace('/');
      return;
    }

    await auth.login({ email: email.value.trim(), password: password.value });
    const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : '/';
    router.replace(redirect);
  } catch (err) {
    errorMessage.value = extractApiError(
      err,
      isRegister.value
        ? 'Gagal mendaftar. Periksa kembali data yang Anda masukkan.'
        : 'Gagal masuk. Periksa kembali email dan kata sandi.',
    );
  }
}
</script>

<template>
  <main class="min-h-screen bg-surface flex flex-col lg:flex-row">
    <!-- Left editorial panel matching design/stitch/login_autentikasi_tirta_mina -->
    <section
      class="hidden lg:flex lg:w-[54%] bg-surface-container-low relative p-12 xl:p-14 flex-col justify-between overflow-hidden border-r border-outline-variant/30"
    >
      <div class="absolute -top-32 -left-32 w-96 h-96 rounded-full bg-secondary-container/40 blur-3xl pointer-events-none" />
      <div class="absolute bottom-10 right-0 w-80 h-80 rounded-full bg-primary-fixed/40 blur-3xl pointer-events-none" />

      <div class="relative z-10">
        <div class="flex items-center gap-3.5 mb-8">
          <div class="w-12 h-12 rounded-md bg-primary-container text-on-primary flex items-center justify-center shadow-soft">
            <AppIcon name="water" :size="28" />
          </div>
          <div>
            <span class="text-headline-sm font-bold text-primary tracking-tight">Tirta Mina</span>
            <p class="text-body-sm text-on-surface-variant font-medium">
              Sistem Monitoring &amp; Kontrol Akuakultur IoT
            </p>
          </div>
        </div>

        <div class="max-w-xl mt-6">
          <h1 class="text-headline-lg font-bold text-on-surface tracking-tight leading-tight">
            Kendali Kualitas Air Kolam dalam Genggaman Petambak.
          </h1>
          <p class="text-body-md text-on-surface-variant mt-3 leading-relaxed">
            Pantau pH, suhu air, tinggi air, dan kendalikan heater, filter, serta pemberian pakan
            terjadwal secara jarak jauh dengan pengaman otomatis di perangkat.
          </p>
        </div>
      </div>

      <div class="relative z-10 my-8 space-y-3.5 max-w-xl">
        <div class="bg-surface-container-lowest/90 rounded-lg p-4 border border-outline-variant/40 shadow-soft flex items-center justify-between">
          <div class="flex items-center gap-3.5">
            <div class="w-10 h-10 rounded-md bg-surface-container text-secondary flex items-center justify-center">
              <AppIcon name="hub" :size="22" />
            </div>
            <div>
              <h2 class="text-label-lg font-semibold text-on-surface">Pemantauan Multi-Kolam</h2>
              <p class="text-body-sm text-on-surface-variant">Nila &amp; Gurami dalam satu dasbor</p>
            </div>
          </div>
          <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-secondary-container text-on-surface text-label-sm font-semibold">
            <AppIcon name="check_circle" :size="15" class="text-nominal" />
            <span>Terintegrasi</span>
          </span>
        </div>

        <div class="bg-surface-container-lowest/90 rounded-lg p-4 border border-outline-variant/40 shadow-soft">
          <div class="flex items-center gap-2 pb-3 mb-3 border-b border-outline-variant/20">
            <AppIcon name="sensors" :size="18" class="text-primary" />
            <span class="text-label-md text-on-surface">Sensor Perangkat ESP32</span>
          </div>
          <div class="grid grid-cols-3 gap-3">
            <div class="bg-surface-container-low/70 rounded p-2.5 border border-outline-variant/20">
              <p class="text-label-sm text-on-surface-variant">pH Air</p>
              <p class="text-label-lg font-bold text-on-surface mt-0.5">Probe pH</p>
            </div>
            <div class="bg-surface-container-low/70 rounded p-2.5 border border-outline-variant/20">
              <p class="text-label-sm text-on-surface-variant">Suhu Air</p>
              <p class="text-label-lg font-bold text-on-surface mt-0.5">DS18B20</p>
            </div>
            <div class="bg-surface-container-low/70 rounded p-2.5 border border-outline-variant/20">
              <p class="text-label-sm text-on-surface-variant">Tinggi Air</p>
              <p class="text-label-lg font-bold text-on-surface mt-0.5">JSN-SR04T</p>
            </div>
          </div>
        </div>

        <div class="bg-surface-container-lowest/90 rounded-lg p-4 border border-outline-variant/40 shadow-soft flex items-center justify-between">
          <div class="flex items-center gap-3">
            <div class="w-10 h-10 rounded-md bg-tertiary-fixed text-on-tertiary-fixed flex items-center justify-center">
              <AppIcon name="schedule" :size="22" />
            </div>
            <div>
              <h3 class="text-label-lg font-semibold text-on-surface">Heater, Filter &amp; Pakan Otomatis</h3>
              <p class="text-body-sm text-on-surface-variant">
                Jadwal pakan &amp; interlock pengaman berjalan lokal di ESP32
              </p>
            </div>
          </div>
        </div>
      </div>
    </section>
    <!-- Right login / register form panel -->
    <section class="flex-1 lg:w-[46%] bg-surface-container-lowest flex flex-col justify-center px-6 sm:px-10 lg:px-14 py-10">
      <div class="w-full max-w-md mx-auto">
        <div class="flex items-center gap-3 mb-8 lg:hidden">
          <div class="w-10 h-10 rounded-md bg-primary-container text-on-primary flex items-center justify-center shadow-soft">
            <AppIcon name="water" :size="22" />
          </div>
          <div>
            <span class="block text-headline-sm font-bold text-primary leading-tight">Tirta Mina</span>
            <span class="block text-label-sm text-on-surface-variant">Monitoring Akuakultur IoT</span>
          </div>
        </div>

        <div class="mb-6">
          <div class="grid grid-cols-2 gap-1 p-1 rounded-md bg-surface-container-low border border-outline-variant/30 mb-5" role="tablist">
            <button
              type="button"
              role="tab"
              :aria-selected="!isRegister"
              class="min-h-[40px] rounded text-label-md font-semibold transition-colors"
              :class="!isRegister ? 'bg-surface-container-lowest text-primary shadow-soft' : 'text-on-surface-variant hover:text-on-surface'"
              @click="switchMode('login')"
            >
              Masuk
            </button>
            <button
              type="button"
              role="tab"
              :aria-selected="isRegister"
              class="min-h-[40px] rounded text-label-md font-semibold transition-colors"
              :class="isRegister ? 'bg-surface-container-lowest text-primary shadow-soft' : 'text-on-surface-variant hover:text-on-surface'"
              @click="switchMode('register')"
            >
              Daftar Akun
            </button>
          </div>

          <h2 class="text-headline-md font-bold text-on-surface tracking-tight">
            {{ isRegister ? 'Buat Akun Tirta Mina' : 'Selamat Datang Kembali' }}
          </h2>
          <p class="text-body-sm text-on-surface-variant mt-1.5 leading-relaxed">
            {{
              isRegister
                ? 'Daftar gratis untuk mulai membuat dan memantau kolam budidaya Anda sendiri.'
                : 'Masuk ke akun Tirta Mina untuk memantau sensor dan mengatur jadwal aktuator kolam Anda.'
            }}
          </p>
        </div>

        <div
          v-if="sessionExpired && !displayedError"
          class="mb-4 flex items-start gap-2.5 rounded-md bg-warning/15 border border-warning/30 px-3.5 py-3 text-body-sm text-warning-text"
        >
          <AppIcon name="warning" :size="18" class="mt-0.5 shrink-0" />
          <span>Sesi Anda telah berakhir. Silakan masuk kembali.</span>
        </div>

        <div
          v-if="displayedError"
          role="alert"
          class="mb-4 flex items-start gap-2.5 rounded-md bg-danger/10 border border-danger/30 px-3.5 py-3 text-body-sm text-danger"
        >
          <AppIcon name="error" :size="18" class="mt-0.5 shrink-0" />
          <span>{{ displayedError }}</span>
        </div>

        <AppButton type="button" block size="lg" @click="handleGoogleLogin">
          <svg class="w-5 h-5 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
            <path
              fill="currentColor"
              d="M21.35 11.1H12v2.92h5.35c-.23 1.38-1.4 4.04-5.35 4.04-3.22 0-5.85-2.67-5.85-5.96s2.63-5.96 5.85-5.96c1.84 0 3.07.78 3.77 1.45l2.57-2.48C16.69 3.57 14.55 2.6 12 2.6 6.81 2.6 2.6 6.81 2.6 12s4.21 9.4 9.4 9.4c5.43 0 9.03-3.82 9.03-9.19 0-.62-.07-1.09-.18-1.61Z"
            />
          </svg>
          <span>{{ isRegisterMode ? 'Daftar dengan Google' : 'Masuk dengan Google' }}</span>
        </AppButton>

        <div class="relative my-5 flex items-center" aria-hidden="true">
          <div class="flex-grow border-t border-outline-variant/40" />
          <span class="mx-3 shrink-0 text-label-sm text-on-surface-variant uppercase tracking-wider">
            atau
          </span>
          <div class="flex-grow border-t border-outline-variant/40" />
        </div>

        <form class="space-y-4" @submit.prevent="handleSubmit">
          <div v-if="isRegister">
            <label class="block text-label-md text-on-surface mb-1.5 font-semibold" for="nameInput">
              Nama Lengkap
            </label>
            <div class="relative">
              <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-outline">
                <AppIcon name="person" :size="18" />
              </div>
              <input
                id="nameInput"
                v-model="name"
                type="text"
                autocomplete="name"
                required
                maxlength="255"
                placeholder="Nama lengkap Anda"
                class="w-full min-h-[44px] pl-10 pr-4 py-2.5 text-body-sm text-on-surface placeholder:text-outline bg-surface-container-lowest border border-outline-variant rounded focus:outline-none focus:ring-2 focus:ring-secondary-fixed-dim/50 focus:border-primary-container"
              />
            </div>
          </div>

          <div>
            <label class="block text-label-md text-on-surface mb-1.5 font-semibold" for="emailInput">
              Email Pengguna
            </label>
            <div class="relative">
              <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-outline">
                <AppIcon name="mail" :size="18" />
              </div>
              <input
                id="emailInput"
                v-model="email"
                type="email"
                autocomplete="email"
                required
                placeholder="nama@email.com"
                class="w-full min-h-[44px] pl-10 pr-4 py-2.5 text-body-sm text-on-surface placeholder:text-outline bg-surface-container-lowest border border-outline-variant rounded focus:outline-none focus:ring-2 focus:ring-secondary-fixed-dim/50 focus:border-primary-container"
              />
            </div>
          </div>

          <div>
            <label class="block text-label-md text-on-surface mb-1.5 font-semibold" for="passwordInput">
              Kata Sandi
            </label>
            <div class="relative">
              <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-outline">
                <AppIcon name="lock" :size="18" />
              </div>
              <input
                id="passwordInput"
                v-model="password"
                :type="showPassword ? 'text' : 'password'"
                :autocomplete="isRegister ? 'new-password' : 'current-password'"
                :minlength="isRegister ? 8 : undefined"
                required
                :placeholder="isRegister ? 'Minimal 8 karakter' : 'Masukkan kata sandi'"
                class="w-full min-h-[44px] pl-10 pr-11 py-2.5 text-body-sm text-on-surface placeholder:text-outline bg-surface-container-lowest border border-outline-variant rounded focus:outline-none focus:ring-2 focus:ring-secondary-fixed-dim/50 focus:border-primary-container"
              />
              <button
                type="button"
                aria-label="Tampilkan atau sembunyikan kata sandi"
                class="absolute inset-y-0 right-0 px-3 flex items-center text-outline hover:text-on-surface"
                @click="showPassword = !showPassword"
              >
                <AppIcon :name="showPassword ? 'visibility_off' : 'visibility'" :size="18" />
              </button>
            </div>
          </div>

          <div v-if="isRegister">
            <label class="block text-label-md text-on-surface mb-1.5 font-semibold" for="passwordConfirmInput">
              Konfirmasi Kata Sandi
            </label>
            <div class="relative">
              <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-outline">
                <AppIcon name="lock" :size="18" />
              </div>
              <input
                id="passwordConfirmInput"
                v-model="passwordConfirmation"
                :type="showPassword ? 'text' : 'password'"
                autocomplete="new-password"
                minlength="8"
                required
                placeholder="Ulangi kata sandi"
                class="w-full min-h-[44px] pl-10 pr-4 py-2.5 text-body-sm text-on-surface placeholder:text-outline bg-surface-container-lowest border border-outline-variant rounded focus:outline-none focus:ring-2 focus:ring-secondary-fixed-dim/50 focus:border-primary-container"
              />
            </div>
          </div>

          <AppButton type="submit" variant="secondary" block size="lg" :loading="auth.loading">
            <span>{{ isRegister ? 'Daftar & Mulai Kelola Kolam' : 'Masuk ke Dashboard Kolam' }}</span>
            <AppIcon name="arrow_forward" :size="18" />
          </AppButton>
        </form>

        <p class="mt-6 text-center text-body-sm text-on-surface-variant bg-surface-container-low/70 rounded-md p-3.5 border border-outline-variant/30">
          <template v-if="isRegister">
            Sudah punya akun?
            <button
              type="button"
              class="font-semibold text-primary hover:underline"
              @click="switchMode('login')"
            >
              Masuk di sini
            </button>
          </template>
          <template v-else>
            Belum punya akun?
            <button
              type="button"
              class="font-semibold text-primary hover:underline"
              @click="switchMode('register')"
            >
              Daftar gratis
            </button>
            atau masuk dengan Google untuk langsung membuat kolam Anda.
          </template>
        </p>
      </div>
    </section>
  </main>
</template>

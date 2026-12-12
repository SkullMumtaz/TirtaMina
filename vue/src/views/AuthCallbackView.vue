<script setup>
import { computed, onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import AppButton from '@/components/ui/AppButton.vue';
import AppIcon from '@/components/ui/AppIcon.vue';

const route = useRoute();
const router = useRouter();
const auth = useAuthStore();

const errorCode = ref('');
const customMessage = ref('');
const processing = ref(true);

const ERROR_STATES = {
  not_invited: {
    title: 'Akun Belum Terdaftar',
    description:
      'Alamat email Google Anda belum diizinkan masuk ke sistem. Hubungi administrator untuk mendaftarkan akun dan akses kolam Anda.',
  },
  google_failed: {
    title: 'Gagal Masuk dengan Google',
    description:
      'Autentikasi Google dibatalkan atau email Google belum terverifikasi. Silakan coba kembali.',
  },
  expired_code: {
    title: 'Kode Masuk Kedaluwarsa',
    description:
      'Kode autentikasi Google sudah digunakan atau telah melewati batas waktu 60 detik. Silakan ulangi proses masuk.',
  },
};

const currentError = computed(() => {
  if (!errorCode.value) return null;
  const preset = ERROR_STATES[errorCode.value] || ERROR_STATES.google_failed;
  return {
    title: preset.title,
    description: customMessage.value || preset.description,
  };
});

onMounted(async () => {
  const queryError = typeof route.query.error === 'string' ? route.query.error : '';
  const code = typeof route.query.code === 'string' ? route.query.code.trim() : '';

  if (queryError === 'not_invited' || queryError === 'google_failed') {
    errorCode.value = queryError;
    processing.value = false;
    return;
  }

  if (!code) {
    errorCode.value = 'google_failed';
    processing.value = false;
    return;
  }

  try {
    const loggedInUser = await auth.exchangeGoogleCode(code);
    router.replace(loggedInUser?.has_password === false ? '/set-password' : '/');
  } catch (err) {
    errorCode.value = 'expired_code';
    customMessage.value =
      err?.message || ERROR_STATES.expired_code.description;
    processing.value = false;
  }
});

function backToLogin() {
  router.replace('/login');
}
</script>

<template>
  <main class="min-h-screen bg-surface flex items-center justify-center p-6">
    <div
      class="w-full max-w-md bg-surface-container-lowest rounded-lg p-6 md:p-8 border border-secondary-fixed-dim/25 shadow-soft text-center"
    >
      <div v-if="processing" class="py-6 space-y-3">
        <div
          class="w-12 h-12 rounded-full bg-surface-container text-primary flex items-center justify-center mx-auto"
        >
          <span
            class="h-6 w-6 animate-spin rounded-full border-2 border-primary border-t-transparent"
            aria-hidden="true"
          />
        </div>
        <h1 class="text-headline-sm font-bold text-on-surface">
          Memverifikasi Akun Google...
        </h1>
        <p class="text-body-sm text-on-surface-variant">
          Mohon tunggu sebentar, kami sedang menyiapkan sesi Anda.
        </p>
      </div>

      <div v-else-if="currentError" class="space-y-4" role="alert">
        <div
          class="w-12 h-12 rounded-full bg-danger/15 text-danger flex items-center justify-center mx-auto"
        >
          <AppIcon name="error" :size="26" />
        </div>
        <div>
          <h1 class="text-headline-sm font-bold text-on-surface">
            {{ currentError.title }}
          </h1>
          <p class="text-body-sm text-on-surface-variant mt-1.5 leading-relaxed">
            {{ currentError.description }}
          </p>
        </div>
        <div class="pt-2">
          <AppButton block @click="backToLogin">
            <span>Kembali ke Halaman Masuk</span>
          </AppButton>
        </div>
      </div>
    </div>
  </main>
</template>

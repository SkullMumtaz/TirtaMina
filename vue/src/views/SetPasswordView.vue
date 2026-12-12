<script setup>
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { useAuthStore } from '@/stores/auth';
import AppButton from '@/components/ui/AppButton.vue';
import AppIcon from '@/components/ui/AppIcon.vue';

const router = useRouter();
const auth = useAuthStore();

const password = ref('');
const passwordConfirmation = ref('');
const showPassword = ref(false);
const errorMessage = ref('');

async function handleSubmit() {
  errorMessage.value = '';
  if (password.value !== passwordConfirmation.value) {
    errorMessage.value = 'Konfirmasi kata sandi tidak cocok.';
    return;
  }

  try {
    await auth.setPassword({
      password: password.value,
      password_confirmation: passwordConfirmation.value,
    });
    router.replace('/');
  } catch (err) {
    errorMessage.value = err?.message || 'Gagal menyimpan kata sandi. Pastikan minimal 8 karakter.';
  }
}
</script>

<template>
  <main class="min-h-screen bg-surface flex items-center justify-center p-6">
    <div class="w-full max-w-md bg-surface-container-lowest rounded-lg p-6 md:p-8 border border-outline-variant/40 shadow-soft">
      <div class="flex items-center gap-3 mb-6">
        <div class="w-11 h-11 rounded-md bg-primary-container text-on-primary flex items-center justify-center shadow-soft">
          <AppIcon name="lock" :size="24" />
        </div>
        <div>
          <h1 class="text-headline-sm font-bold text-on-surface">Buat Kata Sandi Akun</h1>
          <p class="text-body-sm text-on-surface-variant">
            Halo, <span class="font-semibold text-on-surface">{{ auth.user?.name }}</span>!
          </p>
        </div>
      </div>

      <p class="text-body-sm text-on-surface-variant mb-5 leading-relaxed bg-surface-container-low/80 p-3.5 rounded-md border border-outline-variant/30">
        Akun Google Anda (<span class="font-medium text-on-surface">{{ auth.user?.email }}</span>) berhasil terhubung. Silakan buat kata sandi baru agar Anda juga bisa masuk secara manual kapan saja.
      </p>

      <div
        v-if="errorMessage"
        role="alert"
        class="mb-4 flex items-start gap-2.5 rounded-md bg-danger/10 border border-danger/30 px-3.5 py-3 text-body-sm text-danger"
      >
        <AppIcon name="error" :size="18" class="mt-0.5 shrink-0" />
        <span>{{ errorMessage }}</span>
      </div>

      <form class="space-y-4" @submit.prevent="handleSubmit">
        <div>
          <label class="block text-label-md text-on-surface mb-1.5 font-semibold" for="newPassword">
            Kata Sandi Baru (Minimal 8 karakter)
          </label>
          <div class="relative">
            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-outline">
              <AppIcon name="lock" :size="18" />
            </div>
            <input
              id="newPassword"
              v-model="password"
              :type="showPassword ? 'text' : 'password'"
              required
              minlength="8"
              placeholder="Masukkan kata sandi baru"
              class="w-full min-h-[44px] pl-10 pr-11 py-2.5 text-body-sm text-on-surface placeholder:text-outline bg-surface-container-lowest border border-outline-variant rounded focus:outline-none focus:ring-2 focus:ring-secondary-fixed-dim/50 focus:border-primary-container"
            />
            <button
              type="button"
              class="absolute inset-y-0 right-0 px-3 flex items-center text-outline hover:text-on-surface"
              @click="showPassword = !showPassword"
            >
              <AppIcon :name="showPassword ? 'visibility_off' : 'visibility'" :size="18" />
            </button>
          </div>
        </div>

        <div>
          <label class="block text-label-md text-on-surface mb-1.5 font-semibold" for="confirmPassword">
            Ulangi Kata Sandi Baru
          </label>
          <div class="relative">
            <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-outline">
              <AppIcon name="lock" :size="18" />
            </div>
            <input
              id="confirmPassword"
              v-model="passwordConfirmation"
              :type="showPassword ? 'text' : 'password'"
              required
              minlength="8"
              placeholder="Ketik ulang kata sandi"
              class="w-full min-h-[44px] pl-10 pr-4 py-2.5 text-body-sm text-on-surface placeholder:text-outline bg-surface-container-lowest border border-outline-variant rounded focus:outline-none focus:ring-2 focus:ring-secondary-fixed-dim/50 focus:border-primary-container"
            />
          </div>
        </div>

        <AppButton type="submit" variant="secondary" block size="lg" :loading="auth.loading">
          <span>Simpan Kata Sandi &amp; Lanjut</span>
          <AppIcon name="arrow_forward" :size="18" />
        </AppButton>
      </form>
    </div>
  </main>
</template>
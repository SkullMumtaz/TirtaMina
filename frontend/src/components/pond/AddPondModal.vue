<script setup>
import { computed, ref, watch } from 'vue';
import { pondsApi } from '@/api/ponds';
import { speciesApi } from '@/api/settings';
import { usePondStore } from '@/stores/pond';
import { extractApiError } from '@/composables/useCommandRunner';
import { formatRelativeTime } from '@/composables/useFormat';
import AppButton from '@/components/ui/AppButton.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import StatusChip from '@/components/ui/StatusChip.vue';

const props = defineProps({
  open: { type: Boolean, default: false },
  speciesList: { type: Array, default: () => [] },
});

const emit = defineEmits(['close', 'created']);

const pondStore = usePondStore();

const step = ref(1); // 1 = verify device, 2 = pond details, 3 = success + one-time token
const deviceCode = ref('');
const claimCode = ref('');
const verifying = ref(false);
const verifyStatus = ref('idle'); // 'idle' | 'connected' | 'error'
const verifyMessage = ref('');
const verifiedDevice = ref(null);

const pondName = ref('');
const selectedSpeciesId = ref('');
const localSpecies = ref([]);
const speciesLoading = ref(false);
const speciesError = ref('');

const creating = ref(false);
const createError = ref('');
const createdPond = ref(null);
const issuedDeviceToken = ref('');
const tokenCopied = ref(false);

const availableSpecies = computed(() =>
  props.speciesList.length ? props.speciesList : localSpecies.value,
);

const dialogTitle = computed(() => {
  if (step.value === 1) return 'Tambah Kolam — Verifikasi Perangkat';
  if (step.value === 2) return 'Tambah Kolam — Detail Kolam';
  return 'Kolam Berhasil Ditambahkan';
});

function resetForm() {
  step.value = 1;
  deviceCode.value = '';
  claimCode.value = '';
  verifying.value = false;
  verifyStatus.value = 'idle';
  verifyMessage.value = '';
  verifiedDevice.value = null;
  pondName.value = '';
  selectedSpeciesId.value = '';
  speciesError.value = '';
  creating.value = false;
  createError.value = '';
  createdPond.value = null;
  issuedDeviceToken.value = '';
  tokenCopied.value = false;
}

async function ensureSpeciesLoaded() {
  if (props.speciesList.length) {
    if (!selectedSpeciesId.value && props.speciesList.length) {
      selectedSpeciesId.value = props.speciesList[0].id;
    }
    return;
  }

  speciesLoading.value = true;
  speciesError.value = '';
  try {
    const res = await speciesApi.list();
    localSpecies.value = res?.data || [];
    if (!selectedSpeciesId.value && localSpecies.value.length) {
      selectedSpeciesId.value = localSpecies.value[0].id;
    }
  } catch (err) {
    speciesError.value = extractApiError(err, 'Gagal memuat daftar spesies ikan.');
  } finally {
    speciesLoading.value = false;
  }
}

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      resetForm();
      ensureSpeciesLoaded();
    }
  },
);

watch([deviceCode, claimCode], () => {
  if (verifyStatus.value !== 'idle' || verifiedDevice.value) {
    verifyStatus.value = 'idle';
    verifyMessage.value = '';
    verifiedDevice.value = null;
  }
});

async function handleVerify() {
  if (verifying.value) return;

  const code = deviceCode.value.trim();
  const claim = claimCode.value.trim();

  if (!code) {
    verifyStatus.value = 'error';
    verifyMessage.value = 'Kode perangkat wajib diisi.';
    return;
  }
  if (!claim) {
    verifyStatus.value = 'error';
    verifyMessage.value = 'Kode klaim wajib diisi.';
    return;
  }

  verifying.value = true;
  verifyStatus.value = 'idle';
  verifyMessage.value = '';
  verifiedDevice.value = null;

  try {
    const res = await pondsApi.verifyDevice({
      device_code: code,
      claim_code: claim,
    });
    verifiedDevice.value = res?.device || { device_code: code, is_online: true };
    verifyStatus.value = 'connected';
    verifyMessage.value = res?.message || 'Perangkat terhubung dan siap diklaim.';
  } catch (err) {
    verifiedDevice.value = null;
    verifyStatus.value = 'error';
    verifyMessage.value = extractApiError(
      err,
      'Verifikasi gagal. Pastikan kode perangkat, kode klaim, dan koneksi perangkat sudah benar.',
    );
  } finally {
    verifying.value = false;
  }
}

function goToStepTwo() {
  if (!verifiedDevice.value) return;
  createError.value = '';
  step.value = 2;
  if (!availableSpecies.value.length && !speciesLoading.value) {
    ensureSpeciesLoaded();
  } else if (!selectedSpeciesId.value && availableSpecies.value.length) {
    selectedSpeciesId.value = availableSpecies.value[0].id;
  }
}

function backToStepOne() {
  createError.value = '';
  step.value = 1;
}

async function handleCreatePond() {
  if (creating.value) return;
  createError.value = '';

  const name = pondName.value.trim();
  if (!name) {
    createError.value = 'Nama kolam wajib diisi.';
    return;
  }
  if (!selectedSpeciesId.value) {
    createError.value = 'Pilih spesies budidaya terlebih dahulu.';
    return;
  }

  creating.value = true;
  try {
    const res = await pondsApi.create({
      device_code: deviceCode.value.trim(),
      claim_code: claimCode.value.trim(),
      name,
      species_id: Number(selectedSpeciesId.value),
    });

    const newPond = res?.pond || res?.data || null;
    createdPond.value = newPond;
    issuedDeviceToken.value = res?.device_token || '';
    tokenCopied.value = false;

    await pondStore.fetchPonds();
    if (newPond?.id) {
      pondStore.selectPond(newPond.id);
    }

    emit('created', {
      pond: newPond,
      device_token: issuedDeviceToken.value,
    });

    if (issuedDeviceToken.value) {
      step.value = 3;
    } else {
      emit('close');
    }
  } catch (err) {
    createError.value = extractApiError(
      err,
      'Gagal membuat kolam. Pastikan perangkat masih terhubung dan belum diklaim.',
    );
  } finally {
    creating.value = false;
  }
}

async function copyIssuedToken() {
  if (!issuedDeviceToken.value || typeof navigator === 'undefined' || !navigator.clipboard) return;
  try {
    await navigator.clipboard.writeText(issuedDeviceToken.value);
    tokenCopied.value = true;
  } catch {
    tokenCopied.value = false;
  }
}

function handleClose() {
  if (verifying.value || creating.value) return;
  emit('close');
}
</script>

<template>
  <AppDialog :open="open" :title="dialogTitle" @close="handleClose">
    <div class="space-y-4">
      <!-- Wizard step indicators -->
      <div v-if="step < 3" class="grid grid-cols-2 gap-2 text-label-sm">
        <div
          class="px-3 py-2 rounded-md border flex items-center gap-2 transition-colors"
          :class="
            step === 1
              ? 'bg-primary-container text-on-primary border-primary-container font-semibold'
              : 'bg-surface-container-low text-on-surface border-outline-variant/30 font-medium'
          "
        >
          <span class="w-5 h-5 rounded-full bg-surface-container-lowest/20 flex items-center justify-center text-[11px] font-bold shrink-0">
            1
          </span>
          <span class="truncate">Verifikasi Perangkat</span>
        </div>
        <div
          class="px-3 py-2 rounded-md border flex items-center gap-2 transition-colors"
          :class="
            step === 2
              ? 'bg-primary-container text-on-primary border-primary-container font-semibold'
              : 'bg-surface-container-low text-on-surface-variant border-outline-variant/30'
          "
        >
          <span class="w-5 h-5 rounded-full bg-surface-container-lowest/20 flex items-center justify-center text-[11px] font-bold shrink-0">
            2
          </span>
          <span class="truncate">Detail Kolam</span>
        </div>
      </div>

      <!-- STEP 1: Verify device_code + claim_code -->
      <form v-if="step === 1" class="space-y-4" @submit.prevent="handleVerify">
        <p class="text-body-sm text-on-surface-variant">
          Masukkan kode perangkat dan kode klaim satu kali dari unit ESP32 Anda. Pastikan perangkat menyala dan terhubung ke jaringan.
        </p>

        <div>
          <label for="claim-device-code" class="block text-label-md font-semibold text-on-surface mb-1">
            Kode Perangkat
          </label>
          <input
            id="claim-device-code"
            v-model="deviceCode"
            type="text"
            maxlength="64"
            required
            autocomplete="off"
            placeholder="Contoh: tm-nila-01"
            class="w-full h-11 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm font-mono text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
          />
        </div>

        <div>
          <label for="claim-code" class="block text-label-md font-semibold text-on-surface mb-1">
            Kode Klaim
          </label>
          <input
            id="claim-code"
            v-model="claimCode"
            type="text"
            maxlength="64"
            required
            autocomplete="off"
            placeholder="Contoh: ABCD1234"
            class="w-full h-11 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm font-mono uppercase text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
          />
        </div>

        <!-- Connection / Verification State -->
        <div
          v-if="verifyStatus === 'connected' && verifiedDevice"
          role="status"
          class="p-3.5 rounded-md bg-nominal/10 border border-nominal/30 space-y-1.5"
        >
          <div class="flex items-center justify-between gap-2">
            <span class="text-label-md font-bold text-on-surface flex items-center gap-1.5">
              <AppIcon name="check_circle" :size="18" class="text-nominal" />
              <span>{{ verifyMessage }}</span>
            </span>
            <StatusChip status="online" label="Terhubung" />
          </div>
          <p class="text-label-sm text-on-surface-variant tnum">
            Perangkat: <strong class="text-on-surface">{{ verifiedDevice.name || verifiedDevice.device_code }}</strong>
            (<code class="font-mono">{{ verifiedDevice.device_code }}</code>)
            <template v-if="verifiedDevice.last_seen_at">
              · Sinyal {{ formatRelativeTime(verifiedDevice.last_seen_at) }}
            </template>
          </p>
        </div>

        <div
          v-else-if="verifyStatus === 'error'"
          role="alert"
          class="p-3.5 rounded-md bg-danger/10 border border-danger/30 space-y-1.5"
        >
          <div class="flex items-center justify-between gap-2">
            <span class="text-label-md font-bold text-danger flex items-center gap-1.5">
              <AppIcon name="error" :size="18" />
              <span>Perangkat Belum Dapat Diklaim</span>
            </span>
            <StatusChip status="offline" label="Tidak Terhubung" />
          </div>
          <p class="text-label-sm text-danger">{{ verifyMessage }}</p>
        </div>

        <div class="flex flex-col-reverse sm:flex-row justify-end gap-2 pt-2">
          <AppButton type="button" variant="secondary" @click="handleClose">
            Batal
          </AppButton>
          <AppButton
            v-if="verifyStatus !== 'connected'"
            type="submit"
            variant="primary"
            :loading="verifying"
          >
            <AppIcon name="router" :size="18" />
            <span>Verifikasi Perangkat</span>
          </AppButton>
          <template v-else>
            <AppButton type="submit" variant="secondary" :loading="verifying">
              <AppIcon name="refresh" :size="16" />
              <span>Cek Ulang</span>
            </AppButton>
            <AppButton type="button" variant="primary" @click="goToStepTwo">
              <span>Lanjut ke Detail Kolam</span>
              <AppIcon name="arrow_forward" :size="18" />
            </AppButton>
          </template>
        </div>
      </form>

      <!-- STEP 2: Pond Name + Species -->
      <form v-else-if="step === 2" class="space-y-4" @submit.prevent="handleCreatePond">
        <div class="p-3 rounded-md bg-surface-container-low border border-outline-variant/30 flex items-center justify-between gap-2">
          <div class="min-w-0">
            <p class="text-label-sm text-on-surface-variant">Perangkat Terverifikasi</p>
            <p class="text-label-md font-bold text-on-surface font-mono truncate">
              {{ verifiedDevice?.device_code || deviceCode.trim() }}
            </p>
          </div>
          <div class="flex items-center gap-2 shrink-0">
            <StatusChip status="online" label="Terhubung" />
            <button
              type="button"
              class="min-h-[36px] px-2 text-label-sm font-semibold text-primary hover:underline focus:outline-none focus-visible:ring-2 focus-visible:ring-primary rounded"
              @click="backToStepOne"
            >
              Ubah
            </button>
          </div>
        </div>

        <div>
          <label for="new-pond-name" class="block text-label-md font-semibold text-on-surface mb-1">
            Nama Kolam
          </label>
          <input
            id="new-pond-name"
            v-model="pondName"
            type="text"
            maxlength="100"
            required
            placeholder="Contoh: Kolam Nila Belakang"
            class="w-full h-11 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
          />
        </div>

        <div>
          <label for="new-pond-species" class="block text-label-md font-semibold text-on-surface mb-1">
            Spesies Budidaya
          </label>
          <select
            id="new-pond-species"
            v-model="selectedSpeciesId"
            :disabled="speciesLoading || !availableSpecies.length"
            required
            class="w-full h-11 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50 disabled:opacity-60"
          >
            <option v-if="speciesLoading" value="" disabled>Memuat daftar spesies...</option>
            <option v-for="sp in availableSpecies" :key="sp.id" :value="sp.id">
              {{ sp.name }}{{ sp.is_verified === false ? ' (Nilai Bawaan)' : '' }}
            </option>
          </select>
          <p v-if="speciesError" class="text-label-sm text-danger mt-1">
            {{ speciesError }}
          </p>
          <p v-else class="text-label-sm text-on-surface-variant mt-1">
            Ambang batas kualitas air bawaan spesies akan diterapkan otomatis ke kolam ini.
          </p>
        </div>

        <div
          v-if="createError"
          role="alert"
          class="p-3 rounded-md bg-danger/10 border border-danger/30 text-label-sm text-danger font-medium"
        >
          {{ createError }}
        </div>

        <div class="flex flex-col-reverse sm:flex-row justify-end gap-2 pt-2">
          <AppButton type="button" variant="secondary" @click="backToStepOne">
            Kembali
          </AppButton>
          <AppButton
            type="submit"
            variant="primary"
            :loading="creating"
            :disabled="speciesLoading || !availableSpecies.length"
          >
            <AppIcon name="add" :size="18" />
            <span>Buat Kolam</span>
          </AppButton>
        </div>
      </form>

      <!-- STEP 3: One-Time Token Confirmation -->
      <div v-else class="space-y-4">
        <div class="p-3.5 rounded-md bg-nominal/10 border border-nominal/30 flex items-start gap-2.5">
          <AppIcon name="check_circle" :size="20" class="text-nominal shrink-0 mt-0.5" />
          <div class="text-body-sm text-on-surface">
            <p class="font-bold">
              Kolam "{{ createdPond?.name || pondName }}" siap digunakan!
            </p>
            <p class="text-label-sm text-on-surface-variant mt-0.5">
              Perangkat telah diklaim dan ambang batas spesies bawaan telah diaktifkan.
            </p>
          </div>
        </div>

        <div class="p-3 rounded-md bg-warning/15 border border-warning/40 flex items-start gap-2 text-label-sm text-warning-text">
          <AppIcon name="warning" :size="18" class="shrink-0 mt-0.5" />
          <span>
            Simpan token perangkat di bawah ini untuk konfigurasi firmware/bridge ESP32. Token ini hanya ditampilkan satu kali.
          </span>
        </div>

        <div class="p-3 rounded-md bg-surface-container-low border border-outline-variant/40 font-mono text-body-sm text-on-surface break-all select-all">
          {{ issuedDeviceToken }}
        </div>

        <p v-if="tokenCopied" class="text-label-sm text-nominal font-semibold">
          Token perangkat berhasil disalin ke clipboard.
        </p>

        <div class="flex flex-col-reverse sm:flex-row justify-end gap-2 pt-2">
          <AppButton type="button" variant="secondary" @click="copyIssuedToken">
            <AppIcon v-if="tokenCopied" name="check" :size="16" />
            <span>{{ tokenCopied ? 'Tersalin' : 'Salin Token' }}</span>
          </AppButton>
          <AppButton type="button" variant="primary" @click="emit('close')">
            <span>Selesai &amp; Buka Kolam</span>
          </AppButton>
        </div>
      </div>
    </div>
  </AppDialog>
</template>

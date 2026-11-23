<script setup>
import { computed, ref, watch } from 'vue';
import { controlApi } from '@/api/control';
import { extractApiError } from '@/composables/useCommandRunner';
import { formatWibDateTime } from '@/composables/useFormat';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import StatusChip from '@/components/ui/StatusChip.vue';

const props = defineProps({
  pond: { type: Object, required: true },
  commandPending: { type: Boolean, default: false },
  hasDevice: { type: Boolean, default: false },
});

const emit = defineEmits(['calibrated', 'test-feed']);

const isCalibrated = computed(
  () => props.pond.grams_per_second !== null && Number(props.pond.grams_per_second) > 0,
);
const maxDuration = computed(() => Math.max(1, Number(props.pond.feed_max_duration_s) || 15));

const modalOpen = ref(false);
const testDuration = ref(Math.min(5, maxDuration.value));
const weighedGrams = ref('');
const saving = ref(false);
const modalError = ref('');
const successBanner = ref('');

watch(
  () => [props.pond.id, props.pond.feed_max_duration_s],
  () => {
    testDuration.value = Math.min(5, maxDuration.value);
    modalError.value = '';
    successBanner.value = '';
  },
);

const calculatedRate = computed(() => {
  const dur = Number(testDuration.value);
  const grams = Number(weighedGrams.value);
  if (!Number.isFinite(dur) || dur < 1 || !Number.isFinite(grams) || grams <= 0) {
    return null;
  }
  return Number((grams / dur).toFixed(2));
});

function openModal() {
  testDuration.value = Math.min(5, maxDuration.value);
  weighedGrams.value = '';
  modalError.value = '';
  modalOpen.value = true;
}

function runTestDispense() {
  const dur = Math.round(Number(testDuration.value));
  if (!Number.isInteger(dur) || dur < 1 || dur > maxDuration.value) {
    modalError.value = `Durasi uji harus bilangan bulat antara 1 dan ${maxDuration.value} detik.`;
    return;
  }
  modalError.value = '';
  testDuration.value = dur;
  emit('test-feed', dur);
}

async function saveCalibration() {
  if (saving.value) return;
  modalError.value = '';

  const dur = Math.round(Number(testDuration.value));
  const grams = Number(weighedGrams.value);

  if (!Number.isInteger(dur) || dur < 1 || dur > 300) {
    modalError.value = 'Durasi uji harus bilangan bulat antara 1 dan 300 detik.';
    return;
  }
  if (!Number.isFinite(grams) || grams <= 0 || grams > 50000) {
    modalError.value = 'Masukkan berat pakan tertimbang lebih dari 0 gram.';
    return;
  }

  saving.value = true;
  try {
    const res = await controlApi.calibrateFeeder(props.pond.id, {
      test_duration_s: dur,
      weighed_grams: grams,
    });
    modalOpen.value = false;
    successBanner.value = `Kalibrasi tersimpan (${res?.data?.grams_per_second ?? calculatedRate.value} g/detik).`;
    emit('calibrated', res?.data || null);
  } catch (err) {
    modalError.value = extractApiError(err, 'Gagal menyimpan kalibrasi feeder.');
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <AppCard class="space-y-3.5">
    <div class="flex items-start justify-between gap-3">
      <div class="flex items-center gap-3 min-w-0">
        <div
          class="w-11 h-11 rounded-md flex items-center justify-center shrink-0"
          :class="isCalibrated ? 'bg-secondary-container text-tertiary' : 'bg-warning/15 text-warning-text'"
        >
          <AppIcon name="scale" :size="22" />
        </div>
        <div class="min-w-0">
          <h3 class="text-label-lg font-bold text-on-surface">Kalibrasi Dispenser Pakan</h3>
          <p class="text-label-sm text-on-surface-variant">
            Konversi durasi bukaan servo (detik) ke estimasi gram
          </p>
        </div>
      </div>

      <StatusChip
        :status="isCalibrated ? 'normal' : 'warning'"
        :label="isCalibrated ? 'Terkalibrasi' : 'Belum Dikalibrasi'"
      />
    </div>

    <div class="p-3.5 rounded-md bg-surface-container-low border border-outline-variant/25 space-y-1.5">
      <template v-if="isCalibrated">
        <div class="flex items-baseline justify-between gap-2">
          <span class="text-label-sm text-on-surface-variant">Laju Pakan Terukur</span>
          <span class="text-headline-sm font-bold text-primary tnum">
            {{ pond.grams_per_second }} g/detik
          </span>
        </div>
        <p class="text-label-sm text-on-surface-variant tnum">
          Terakhir dikalibrasi: {{ formatWibDateTime(pond.calibrated_at) }}
        </p>
      </template>
      <template v-else>
        <p class="text-body-sm text-on-surface">
          Dispenser belum dikalibrasi. Sebelum kalibrasi, sistem hanya menampilkan durasi bukaan dalam detik.
        </p>
      </template>
    </div>

    <p v-if="successBanner" class="text-label-sm text-nominal font-semibold">
      {{ successBanner }}
    </p>

    <AppButton variant="secondary" block @click="openModal">
      <AppIcon name="tune" :size="18" />
      <span>{{ isCalibrated ? 'Kalibrasi Ulang Dispenser' : 'Mulai Kalibrasi Dispenser' }}</span>
    </AppButton>

    <AppDialog
      :open="modalOpen"
      title="Kalibrasi Dispenser Pakan"
      @close="modalOpen = false"
    >
      <form class="space-y-4" @submit.prevent="saveCalibration">
        <div class="p-3 rounded-md bg-surface-container-low border border-outline-variant/25 space-y-2.5">
          <p class="text-label-md font-bold text-on-surface">
            Langkah 1 · Uji Buka Pintu Servo
          </p>
          <p class="text-label-sm text-on-surface-variant">
            Tampung pakan yang keluar saat gerbang dibuka selama durasi uji (N detik).
          </p>
          <div class="flex flex-wrap items-end gap-2">
            <div class="flex-1 min-w-[120px]">
              <label :for="`cal-dur-${pond.id}`" class="block text-label-sm text-on-surface-variant mb-1">
                Durasi Uji (detik)
              </label>
              <input
                :id="`cal-dur-${pond.id}`"
                v-model.number="testDuration"
                type="number"
                min="1"
                :max="maxDuration"
                step="1"
                class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface tnum focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
              />
            </div>

            <AppButton
              type="button"
              variant="secondary"
              size="sm"
              :disabled="commandPending || !hasDevice"
              @click="runTestDispense"
            >
              <AppIcon name="play_arrow" :size="16" />
              <span>Uji Buka ({{ testDuration }} dtk)</span>
            </AppButton>
          </div>
          <p v-if="!hasDevice" class="text-label-sm text-on-surface-variant">
            Perangkat belum terhubung — Anda tetap dapat memasukkan hasil uji timbangan secara manual.
          </p>
        </div>

        <div class="p-3 rounded-md bg-surface-container-low border border-outline-variant/25 space-y-2.5">
          <p class="text-label-md font-bold text-on-surface">
            Langkah 2 · Timbang &amp; Simpan Hasil
          </p>
          <div>
            <label :for="`cal-grams-${pond.id}`" class="block text-label-sm text-on-surface-variant mb-1">
              Berat Pakan Tertimbang (gram)
            </label>
            <input
              :id="`cal-grams-${pond.id}`"
              v-model="weighedGrams"
              type="number"
              step="0.1"
              min="0.1"
              max="50000"
              placeholder="Contoh: 45"
              class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface tnum focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
            />
          </div>

          <div
            v-if="calculatedRate !== null"
            class="p-2.5 rounded bg-surface-container-lowest border border-secondary-fixed-dim/30 flex items-center justify-between text-label-sm"
          >
            <span class="text-on-surface-variant">Rasio Terhitung</span>
            <span class="font-bold text-primary tnum">{{ calculatedRate }} g/detik</span>
          </div>
        </div>

        <p v-if="modalError" class="text-label-sm text-danger font-medium">{{ modalError }}</p>

        <div class="flex justify-end gap-2 pt-2">
          <AppButton type="button" variant="secondary" @click="modalOpen = false">
            Batal
          </AppButton>
          <AppButton type="submit" variant="primary" :loading="saving">
            <AppIcon name="save" :size="16" />
            <span>Simpan Kalibrasi</span>
          </AppButton>
        </div>
      </form>
    </AppDialog>
  </AppCard>
</template>

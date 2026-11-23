<script setup>
import { computed, ref, watch } from 'vue';
import { controlApi } from '@/api/control';
import { extractApiError } from '@/composables/useCommandRunner';
import { formatMetricValue, formatWibTime } from '@/composables/useFormat';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import StatusChip from '@/components/ui/StatusChip.vue';

const props = defineProps({
  pond: { type: Object, required: true },
  state: { type: Object, default: null },
  reading: { type: Object, default: null },
  levelCritMin: { type: Number, default: null },
  interlockReason: { type: String, default: '' },
  commandPending: { type: Boolean, default: false },
  hasDevice: { type: Boolean, default: false },
});

const emit = defineEmits(['command', 'updated']);

const mode = computed(() => props.state?.mode || props.pond.filter_mode || 'manual');
const isOn = computed(() => Boolean(props.state?.is_on));

const onMinutes = ref(props.pond.filter_on_min ?? 15);
const everyHours = ref(props.pond.filter_every_h ?? 2);
const savingMode = ref(false);
const savingCycle = ref(false);
const formError = ref('');
const saveMessage = ref('');

watch(
  () => [props.pond.id, props.pond.filter_on_min, props.pond.filter_every_h],
  ([, nextOnMin, nextEveryH]) => {
    onMinutes.value = nextOnMin ?? 15;
    everyHours.value = nextEveryH ?? 2;
    formError.value = '';
  },
);

async function setMode(nextMode) {
  if (savingMode.value || props.commandPending || mode.value === nextMode) return;
  savingMode.value = true;
  formError.value = '';
  saveMessage.value = '';
  try {
    await controlApi.updateActuator(props.pond.id, 'filter', { mode: nextMode });
    saveMessage.value =
      nextMode === 'cycle'
        ? 'Mode siklus filter diaktifkan dan disinkronkan ke ESP32.'
        : 'Mode manual filter diaktifkan.';
    emit('updated');
  } catch (err) {
    formError.value = extractApiError(err, 'Gagal mengubah mode filter.');
  } finally {
    savingMode.value = false;
  }
}

async function saveCycle() {
  if (savingCycle.value || props.commandPending) return;
  formError.value = '';
  saveMessage.value = '';

  const minVal = Math.round(Number(onMinutes.value));
  const hourVal = Math.round(Number(everyHours.value));

  if (!Number.isInteger(minVal) || minVal < 1 || minVal > 1440) {
    formError.value = 'Durasi nyala harus antara 1 dan 1440 menit.';
    return;
  }
  if (!Number.isInteger(hourVal) || hourVal < 1 || hourVal > 24) {
    formError.value = 'Interval siklus harus antara 1 dan 24 jam.';
    return;
  }

  savingCycle.value = true;
  try {
    await controlApi.updateActuator(props.pond.id, 'filter', {
      mode: mode.value,
      filter_on_min: minVal,
      filter_every_h: hourVal,
    });
    saveMessage.value = 'Pengaturan siklus filter tersimpan dan dikirim ke ESP32.';
    emit('updated');
  } catch (err) {
    formError.value = extractApiError(err, 'Gagal menyimpan siklus filter.');
  } finally {
    savingCycle.value = false;
  }
}

function sendCommand(action) {
  emit('command', { type: 'filter', action });
}
</script>

<template>
  <AppCard class="flex flex-col justify-between space-y-4">
    <div class="space-y-4">
      <!-- Header -->
      <div class="flex items-start justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
          <div
            class="w-11 h-11 rounded-md flex items-center justify-center shrink-0"
            :class="isOn ? 'bg-secondary text-on-secondary' : 'bg-surface-container text-secondary'"
          >
            <AppIcon name="water_pump" :size="24" />
          </div>
          <div class="min-w-0">
            <h3 class="text-label-lg font-bold text-on-surface">Filter Air</h3>
            <p class="text-label-sm text-on-surface-variant">
              Relai Pompa Filter · Mode {{ mode === 'cycle' ? 'Siklus' : 'Manual' }}
            </p>
          </div>
        </div>

        <StatusChip :status="isOn ? 'normal' : 'unknown'" :label="isOn ? 'Aktif (Menyala)' : 'Siaga (Mati)'" />
      </div>

      <!-- Mode Selector -->
      <div class="grid grid-cols-2 p-1 bg-surface-container-low rounded-md border border-outline-variant/25 gap-1">
        <button
          type="button"
          :disabled="commandPending || savingMode"
          class="min-h-[44px] md:min-h-[40px] px-3 py-1.5 rounded text-label-md font-semibold transition-all disabled:opacity-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
          :class="
            mode === 'cycle'
              ? 'bg-primary-container text-on-primary shadow-soft'
              : 'text-on-surface-variant hover:text-on-surface'
          "
          @click="setMode('cycle')"
        >
          Mode Siklus
        </button>
        <button
          type="button"
          :disabled="commandPending || savingMode"
          class="min-h-[44px] md:min-h-[40px] px-3 py-1.5 rounded text-label-md font-semibold transition-all disabled:opacity-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
          :class="
            mode === 'manual'
              ? 'bg-primary-container text-on-primary shadow-soft'
              : 'text-on-surface-variant hover:text-on-surface'
          "
          @click="setMode('manual')"
        >
          Mode Manual
        </button>
      </div>

      <!-- Telemetry & Interlock Box -->
      <div class="p-3.5 rounded-md bg-surface-container-low border border-outline-variant/25 space-y-2 text-label-sm">
        <div class="flex items-center justify-between gap-2">
          <span class="text-on-surface-variant">Tinggi Air Saat Ini</span>
          <span class="font-bold text-on-surface tnum">
            {{ formatMetricValue(reading?.water_level_cm, 1) }} cm
          </span>
        </div>

        <div class="flex items-center justify-between gap-2">
          <span class="text-on-surface-variant">Jadwal Siklus</span>
          <span class="font-semibold text-secondary tnum">
            <template v-if="mode === 'cycle'">
              Nyala {{ pond.filter_on_min }} menit tiap {{ pond.filter_every_h }} jam
            </template>
            <template v-else>Kendali Manual</template>
          </span>
        </div>

        <div v-if="state?.updated_at" class="flex items-center justify-between gap-2">
          <span class="text-on-surface-variant">Pembaruan Status</span>
          <span class="text-on-surface-variant tnum">{{ formatWibTime(state.updated_at) }}</span>
        </div>

        <div
          class="pt-2 border-t border-outline-variant/25 flex items-start gap-1.5"
          :class="interlockReason ? 'text-danger font-medium' : 'text-secondary'"
        >
          <AppIcon name="security" :size="16" class="shrink-0 mt-0.5" />
          <span>
            <template v-if="interlockReason">{{ interlockReason }}</template>
            <template v-else>
              Interlock cegah pompa kering: terkunci otomatis jika tinggi air
              <template v-if="levelCritMin !== null">&lt; {{ levelCritMin }} cm</template>
              <template v-else>di bawah batas kritis</template>.
            </template>
          </span>
        </div>
      </div>

      <!-- Cycle Settings Form -->
      <form class="space-y-3 pt-1" @submit.prevent="saveCycle">
        <p class="text-label-md font-semibold text-on-surface">Pengaturan Siklus Filter</p>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label :for="`filter-min-${pond.id}`" class="block text-label-sm text-on-surface-variant mb-1">
              Durasi Nyala (menit)
            </label>
            <input
              :id="`filter-min-${pond.id}`"
              v-model.number="onMinutes"
              type="number"
              step="1"
              min="1"
              max="1440"
              :disabled="commandPending || savingCycle"
              class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface tnum focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50 disabled:opacity-50"
            />
          </div>
          <div>
            <label :for="`filter-hour-${pond.id}`" class="block text-label-sm text-on-surface-variant mb-1">
              Setiap (jam)
            </label>
            <input
              :id="`filter-hour-${pond.id}`"
              v-model.number="everyHours"
              type="number"
              step="1"
              min="1"
              max="24"
              :disabled="commandPending || savingCycle"
              class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface tnum focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50 disabled:opacity-50"
            />
          </div>
        </div>

        <p v-if="formError" class="text-label-sm text-danger font-medium">{{ formError }}</p>
        <p v-else-if="saveMessage" class="text-label-sm text-nominal font-medium">{{ saveMessage }}</p>

        <AppButton
          type="submit"
          variant="secondary"
          size="sm"
          block
          :loading="savingCycle"
          :disabled="commandPending"
        >
          <AppIcon name="save" :size="16" />
          <span>Simpan Pengaturan Siklus</span>
        </AppButton>
      </form>
    </div>

    <!-- Manual Command Actions -->
    <div class="pt-3 border-t border-outline-variant/20 space-y-2">
      <p class="text-label-sm font-semibold text-on-surface-variant">Kendali Perintah Langsung (ESP32)</p>
      <div class="grid grid-cols-2 gap-2">
        <AppButton
          variant="primary"
          :disabled="commandPending || !hasDevice"
          @click="sendCommand('on')"
        >
          <AppIcon name="power" :size="18" />
          <span>Nyalakan</span>
        </AppButton>
        <AppButton
          variant="secondary"
          :disabled="commandPending || !hasDevice"
          @click="sendCommand('off')"
        >
          <AppIcon name="power" :size="18" />
          <span>Matikan</span>
        </AppButton>
      </div>
    </div>
  </AppCard>
</template>

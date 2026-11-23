<script setup>
import { computed, ref, watch } from 'vue';
import { controlApi } from '@/api/control';
import { useAuthStore } from '@/stores/auth';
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
  tempCritMax: { type: Number, default: null },
  interlockReason: { type: String, default: '' },
  commandPending: { type: Boolean, default: false },
  hasDevice: { type: Boolean, default: false },
});

const auth = useAuthStore();
const emit = defineEmits(['command', 'updated']);

const mode = computed(() => props.state?.mode || 'auto');
const isOn = computed(() => Boolean(props.state?.is_on));

const onBelow = ref(props.pond.heater_on_below_c ?? 25);
const offAbove = ref(props.pond.heater_off_above_c ?? 29);
const savingMode = ref(false);
const savingThresholds = ref(false);
const formError = ref('');
const saveMessage = ref('');

watch(
  () => [props.pond.id, props.pond.heater_on_below_c, props.pond.heater_off_above_c],
  ([, nextOn, nextOff]) => {
    onBelow.value = nextOn ?? 25;
    offAbove.value = nextOff ?? 29;
    formError.value = '';
  },
);

async function setMode(nextMode) {
  if (savingMode.value || props.commandPending || mode.value === nextMode) return;
  savingMode.value = true;
  formError.value = '';
  saveMessage.value = '';
  try {
    await controlApi.updateActuator(props.pond.id, 'heater', { mode: nextMode });
    saveMessage.value =
      nextMode === 'auto'
        ? 'Mode otomatis heater disimpan dan disinkronkan ke ESP32.'
        : 'Mode manual heater diaktifkan.';
    emit('updated');
  } catch (err) {
    formError.value = extractApiError(err, 'Gagal mengubah mode heater.');
  } finally {
    savingMode.value = false;
  }
}

async function saveThresholds() {
  if (!auth.isAdmin || savingThresholds.value || props.commandPending) return;
  formError.value = '';
  saveMessage.value = '';

  const onVal = Number(onBelow.value);
  const offVal = Number(offAbove.value);

  if (!Number.isFinite(onVal) || onVal < 10 || onVal > 45) {
    formError.value = 'Suhu nyala harus di antara 10°C dan 45°C.';
    return;
  }
  if (!Number.isFinite(offVal) || offVal < 10 || offVal > 45) {
    formError.value = 'Suhu mati harus di antara 10°C dan 45°C.';
    return;
  }
  if (onVal >= offVal) {
    formError.value = 'Suhu mati heater harus lebih tinggi dari suhu nyala heater.';
    return;
  }

  savingThresholds.value = true;
  try {
    await controlApi.updateActuator(props.pond.id, 'heater', {
      mode: mode.value,
      heater_on_below_c: onVal,
      heater_off_above_c: offVal,
    });
    saveMessage.value = 'Ambang hysteresis heater tersimpan dan dikirim ke ESP32.';
    emit('updated');
  } catch (err) {
    formError.value = extractApiError(err, 'Gagal menyimpan ambang heater.');
  } finally {
    savingThresholds.value = false;
  }
}

function sendCommand(action) {
  emit('command', { type: 'heater', action });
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
            :class="isOn ? 'bg-primary-container text-on-primary' : 'bg-surface-container text-primary'"
          >
            <AppIcon name="mode_heat" :size="24" />
          </div>
          <div class="min-w-0">
            <h3 class="text-label-lg font-bold text-on-surface">Pemanas Air (Heater)</h3>
            <p class="text-label-sm text-on-surface-variant">
              Relai Pemanas · Mode {{ mode === 'auto' ? 'Otomatis' : 'Manual' }}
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
            mode === 'auto'
              ? 'bg-primary-container text-on-primary shadow-soft'
              : 'text-on-surface-variant hover:text-on-surface'
          "
          @click="setMode('auto')"
        >
          Mode Otomatis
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
          <span class="text-on-surface-variant">Suhu Air Saat Ini</span>
          <span class="font-bold text-on-surface tnum">
            {{ formatMetricValue(reading?.water_temp_c, 1) }} °C
          </span>
        </div>

        <div class="flex items-center justify-between gap-2">
          <span class="text-on-surface-variant">Aturan Otomatis (Hysteresis)</span>
          <span class="font-semibold text-primary tnum">
            <template v-if="pond.heater_on_below_c != null && pond.heater_off_above_c != null">
              Nyala &lt; {{ pond.heater_on_below_c }}°C · Mati &gt; {{ pond.heater_off_above_c }}°C
            </template>
            <template v-else>Belum diatur</template>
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
              Interlock aktif di ESP32 &amp; server: terkunci jika tinggi air
              <template v-if="levelCritMin !== null">&lt; {{ levelCritMin }} cm</template>
              <template v-else>di bawah batas kritis</template>
              <template v-if="tempCritMax !== null"> atau suhu air ≥ {{ tempCritMax }}°C</template>.
            </template>
          </span>
        </div>
      </div>

      <!-- Threshold Form -->
      <form class="space-y-3 pt-1" @submit.prevent="saveThresholds">
        <div class="flex items-center justify-between gap-2">
          <p class="text-label-md font-semibold text-on-surface">Pengaturan Batas Suhu Heater</p>
          <span v-if="!auth.isAdmin" class="text-label-sm text-on-surface-variant font-medium">Khusus Admin</span>
        </div>
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label :for="`heater-on-${pond.id}`" class="block text-label-sm text-on-surface-variant mb-1">
              Nyala di bawah (°C)
            </label>
            <input
              :id="`heater-on-${pond.id}`"
              v-model.number="onBelow"
              type="number"
              step="0.5"
              min="10"
              max="45"
              :disabled="!auth.isAdmin || commandPending || savingThresholds"
              class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface tnum focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50 disabled:opacity-50"
            />
          </div>
          <div>
            <label :for="`heater-off-${pond.id}`" class="block text-label-sm text-on-surface-variant mb-1">
              Mati di atas (°C)
            </label>
            <input
              :id="`heater-off-${pond.id}`"
              v-model.number="offAbove"
              type="number"
              step="0.5"
              min="10"
              max="45"
              :disabled="!auth.isAdmin || commandPending || savingThresholds"
              class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface tnum focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50 disabled:opacity-50"
            />
          </div>
        </div>

        <p v-if="formError" class="text-label-sm text-danger font-medium">{{ formError }}</p>
        <p v-else-if="saveMessage" class="text-label-sm text-nominal font-medium">{{ saveMessage }}</p>

        <AppButton
          v-if="auth.isAdmin"
          type="submit"
          variant="secondary"
          size="sm"
          block
          :loading="savingThresholds"
          :disabled="commandPending"
        >
          <AppIcon name="save" :size="16" />
          <span>Simpan Pengaturan Heater</span>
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

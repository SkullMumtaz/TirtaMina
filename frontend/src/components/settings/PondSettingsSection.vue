<script setup>
import { ref, watch } from 'vue';
import { pondsApi } from '@/api/ponds';
import { extractApiError } from '@/composables/useCommandRunner';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import EmptyState from '@/components/ui/EmptyState.vue';

const props = defineProps({
  pond: { type: Object, default: null },
  ponds: { type: Array, default: () => [] },
  speciesList: { type: Array, default: () => [] },
  isAdmin: { type: Boolean, default: false },
});

const emit = defineEmits(['select-pond', 'updated', 'add-pond']);

const name = ref('');
const speciesId = ref('');
const heaterOnBelow = ref('');
const heaterOffAbove = ref('');
const filterMode = ref('cycle');
const filterOnMin = ref(15);
const filterEveryH = ref(2);
const feedMaxPerDay = ref(4);
const feedMinGapMin = ref(120);
const feedMaxDurationS = ref(15);

const saving = ref(false);
const formError = ref('');
const saveMessage = ref('');

function syncFromPond(p) {
  if (!p) return;
  name.value = p.name || '';
  speciesId.value = p.species_id ?? '';
  heaterOnBelow.value = p.heater_on_below_c ?? '';
  heaterOffAbove.value = p.heater_off_above_c ?? '';
  filterMode.value = p.filter_mode || 'manual';
  filterOnMin.value = p.filter_on_min ?? 15;
  filterEveryH.value = p.filter_every_h ?? 2;
  feedMaxPerDay.value = p.feed_max_per_day ?? 4;
  feedMinGapMin.value = p.feed_min_gap_min ?? 120;
  feedMaxDurationS.value = p.feed_max_duration_s ?? 15;
  formError.value = '';
  saveMessage.value = '';
}

watch(() => props.pond, syncFromPond, { immediate: true });

async function submit() {
  if (!props.pond || saving.value) return;
  formError.value = '';
  saveMessage.value = '';

  const trimmedName = name.value.trim();
  if (!trimmedName) {
    formError.value = 'Nama kolam tidak boleh kosong.';
    return;
  }

  const payload = {
    name: trimmedName,
    filter_mode: filterMode.value,
    filter_on_min: Math.round(Number(filterOnMin.value)),
    filter_every_h: Math.round(Number(filterEveryH.value)),
  };

  if (props.isAdmin) {
    const onVal = heaterOnBelow.value === '' || heaterOnBelow.value === null ? null : Number(heaterOnBelow.value);
    const offVal = heaterOffAbove.value === '' || heaterOffAbove.value === null ? null : Number(heaterOffAbove.value);

    if (onVal !== null && (!Number.isFinite(onVal) || onVal < 10 || onVal > 45)) {
      formError.value = 'Suhu nyala heater harus antara 10°C dan 45°C.';
      return;
    }
    if (offVal !== null && (!Number.isFinite(offVal) || offVal < 10 || offVal > 45)) {
      formError.value = 'Suhu mati heater harus antara 10°C dan 45°C.';
      return;
    }
    if (onVal !== null && offVal !== null && onVal >= offVal) {
      formError.value = 'Suhu mati heater harus lebih tinggi dari suhu nyala heater.';
      return;
    }

    payload.species_id = Number(speciesId.value);
    payload.heater_on_below_c = onVal;
    payload.heater_off_above_c = offVal;
    payload.feed_max_per_day = Math.round(Number(feedMaxPerDay.value));
    payload.feed_min_gap_min = Math.round(Number(feedMinGapMin.value));
    payload.feed_max_duration_s = Math.round(Number(feedMaxDurationS.value));
  }

  saving.value = true;
  try {
    const res = await pondsApi.update(props.pond.id, payload);
    saveMessage.value = 'Pengaturan kolam tersimpan dan disinkronkan ke ESP32.';
    emit('updated', res?.data || null);
  } catch (err) {
    formError.value = extractApiError(err, 'Gagal menyimpan pengaturan kolam.');
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <AppCard class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-outline-variant/25">
      <div class="flex items-center gap-2.5">
        <div class="w-10 h-10 rounded-md bg-surface-container text-primary flex items-center justify-center shrink-0">
          <AppIcon name="water" :size="22" />
        </div>
        <div>
          <h3 class="text-headline-sm font-bold text-on-surface">Pengaturan Kolam</h3>
          <p class="text-label-sm text-on-surface-variant">
            Spesies aktif, batas heater, siklus filter, dan batas pakan harian
          </p>
        </div>
      </div>

      <div class="flex flex-wrap items-center gap-2.5">
        <div v-if="ponds.length > 1" class="w-full sm:w-56">
          <select
            aria-label="Pilih kolam untuk diatur"
            :value="pond?.id"
            class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm font-semibold text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
            @change="emit('select-pond', Number($event.target.value))"
          >
            <option v-for="item in ponds" :key="item.id" :value="item.id">
              {{ item.name }}
            </option>
          </select>
        </div>
        <AppButton variant="primary" size="sm" @click="emit('add-pond')">
          <AppIcon name="add" :size="18" />
          <span>Tambah Kolam</span>
        </AppButton>
      </div>
    </div>

    <EmptyState
      v-if="!pond"
      icon="water"
      title="Belum ada kolam tersedia"
      description="Tambahkan kolam baru dengan menautkan perangkat ESP32 yang aktif menggunakan kode klaim."
    >
      <template #action>
        <AppButton variant="primary" @click="emit('add-pond')">
          <AppIcon name="add" :size="18" />
          <span>Tambah Kolam</span>
        </AppButton>
      </template>
    </EmptyState>

    <form v-else class="space-y-5" @submit.prevent="submit">
      <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        <div>
          <label for="ps-name" class="block text-label-md font-semibold text-on-surface mb-1">
            Nama Kolam
          </label>
          <input
            id="ps-name"
            v-model="name"
            type="text"
            maxlength="100"
            required
            class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
          />
        </div>

        <div>
          <label for="ps-species" class="block text-label-md font-semibold text-on-surface mb-1">
            Profil Spesies
          </label>
          <select
            id="ps-species"
            v-model="speciesId"
            :disabled="!isAdmin"
            required
            class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50 disabled:opacity-60 disabled:cursor-not-allowed"
          >
            <option v-for="sp in speciesList" :key="sp.id" :value="sp.id">
              {{ sp.name }}{{ sp.is_verified === false ? ' (Belum Diverifikasi)' : '' }}
            </option>
          </select>
        </div>
      </div>

      <!-- Heater & Filter -->
      <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <div class="p-4 rounded-md bg-surface-container-low border border-outline-variant/25 space-y-3">
          <div class="flex items-center justify-between gap-2">
            <p class="text-label-md font-bold text-on-surface">Batas Otomatis Heater</p>
            <span v-if="!isAdmin" class="text-label-sm text-on-surface-variant font-medium">Khusus Admin</span>
          </div>
          <div class="grid grid-cols-2 gap-3">
            <div>
              <label for="ps-heat-on" class="block text-label-sm text-on-surface-variant mb-1">
                Nyala di bawah (°C)
              </label>
              <input
                id="ps-heat-on"
                v-model="heaterOnBelow"
                type="number"
                step="0.5"
                min="10"
                max="45"
                :disabled="!isAdmin"
                class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface tnum focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50 disabled:opacity-60 disabled:cursor-not-allowed"
              />
            </div>
            <div>
              <label for="ps-heat-off" class="block text-label-sm text-on-surface-variant mb-1">
                Mati di atas (°C)
              </label>
              <input
                id="ps-heat-off"
                v-model="heaterOffAbove"
                type="number"
                step="0.5"
                min="10"
                max="45"
                :disabled="!isAdmin"
                class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface tnum focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50 disabled:opacity-60 disabled:cursor-not-allowed"
              />
            </div>
          </div>
        </div>

        <div class="p-4 rounded-md bg-surface-container-low border border-outline-variant/25 space-y-3">
          <p class="text-label-md font-bold text-on-surface">Siklus Filter Air</p>
          <div class="grid grid-cols-3 gap-2.5">
            <div>
              <label for="ps-filter-mode" class="block text-label-sm text-on-surface-variant mb-1">
                Mode
              </label>
              <select
                id="ps-filter-mode"
                v-model="filterMode"
                class="w-full h-10 px-2.5 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
              >
                <option value="cycle">Siklus</option>
                <option value="manual">Manual</option>
              </select>
            </div>
            <div>
              <label for="ps-filter-min" class="block text-label-sm text-on-surface-variant mb-1">
                Nyala (mnt)
              </label>
              <input
                id="ps-filter-min"
                v-model.number="filterOnMin"
                type="number"
                min="1"
                max="1440"
                required
                class="w-full h-10 px-2.5 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface tnum focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
              />
            </div>
            <div>
              <label for="ps-filter-hr" class="block text-label-sm text-on-surface-variant mb-1">
                Tiap (jam)
              </label>
              <input
                id="ps-filter-hr"
                v-model.number="filterEveryH"
                type="number"
                min="1"
                max="24"
                required
                class="w-full h-10 px-2.5 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface tnum focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
              />
            </div>
          </div>
        </div>
      </div>

      <!-- Feed Limits -->
      <div class="p-4 rounded-md bg-surface-container-low border border-outline-variant/25 space-y-3">
        <div class="flex items-center justify-between gap-2">
          <p class="text-label-md font-bold text-on-surface">Batas Pemberian Pakan</p>
          <span v-if="!isAdmin" class="text-label-sm text-on-surface-variant font-medium">Khusus Admin</span>
        </div>
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
          <div>
            <label for="ps-feed-day" class="block text-label-sm text-on-surface-variant mb-1">
              Maks Pakan / Hari (kali)
            </label>
            <input
              id="ps-feed-day"
              v-model.number="feedMaxPerDay"
              type="number"
              min="1"
              max="20"
              :disabled="!isAdmin"
              required
              class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface tnum focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50 disabled:opacity-60 disabled:cursor-not-allowed"
            />
          </div>
          <div>
            <label for="ps-feed-gap" class="block text-label-sm text-on-surface-variant mb-1">
              Jeda Minimum (menit)
            </label>
            <input
              id="ps-feed-gap"
              v-model.number="feedMinGapMin"
              type="number"
              min="1"
              max="1440"
              :disabled="!isAdmin"
              required
              class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface tnum focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50 disabled:opacity-60 disabled:cursor-not-allowed"
            />
          </div>
          <div>
            <label for="ps-feed-dur" class="block text-label-sm text-on-surface-variant mb-1">
              Maks Durasi Bukaan (detik)
            </label>
            <input
              id="ps-feed-dur"
              v-model.number="feedMaxDurationS"
              type="number"
              min="1"
              max="300"
              :disabled="!isAdmin"
              required
              class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface tnum focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50 disabled:opacity-60 disabled:cursor-not-allowed"
            />
          </div>
        </div>
      </div>

      <p v-if="formError" class="text-label-sm text-danger font-medium">{{ formError }}</p>
      <p v-else-if="saveMessage" class="text-label-sm text-nominal font-semibold">{{ saveMessage }}</p>

      <div class="flex justify-end">
        <AppButton type="submit" variant="primary" :loading="saving">
          <AppIcon name="save" :size="18" />
          <span>Simpan Pengaturan Kolam</span>
        </AppButton>
      </div>
    </form>
  </AppCard>
</template>

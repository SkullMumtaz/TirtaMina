<script setup>
import { computed, ref, watch } from 'vue';
import { pondsApi } from '@/api/ponds';
import { speciesApi } from '@/api/settings';
import { usePondStore } from '@/stores/pond';
import { extractApiError } from '@/composables/useCommandRunner';
import AppButton from '@/components/ui/AppButton.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import AppIcon from '@/components/ui/AppIcon.vue';

const props = defineProps({
  open: { type: Boolean, default: false },
  speciesList: { type: Array, default: () => [] },
});

const emit = defineEmits(['close', 'created']);

const pondStore = usePondStore();

const pondName = ref('');
const selectedSpeciesId = ref('');
const localSpecies = ref([]);
const speciesLoading = ref(false);
const speciesError = ref('');

const creating = ref(false);
const createError = ref('');

const availableSpecies = computed(() =>
  props.speciesList.length ? props.speciesList : localSpecies.value,
);

function resetForm() {
  pondName.value = '';
  selectedSpeciesId.value = '';
  speciesError.value = '';
  creating.value = false;
  createError.value = '';
}

async function ensureSpeciesLoaded() {
  if (props.speciesList.length) {
    if (!selectedSpeciesId.value) {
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
  { immediate: true },
);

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

  const isFirstPond = pondStore.ponds.length === 0;
  creating.value = true;
  try {
    const res = await pondsApi.create({
      name,
      species_id: Number(selectedSpeciesId.value),
    });

    const newPond = res?.pond || res?.data || null;

    await pondStore.fetchPonds();
    if (newPond?.id) {
      pondStore.selectPond(newPond.id);
    }

    emit('created', { pond: newPond, isFirstPond });
    emit('close');
  } catch (err) {
    createError.value = extractApiError(err, 'Gagal membuat kolam. Silakan coba lagi.');
  } finally {
    creating.value = false;
  }
}

function handleClose() {
  if (creating.value) return;
  emit('close');
}
</script>

<template>
  <AppDialog :open="open" title="Tambah Kolam" @close="handleClose">
    <form class="space-y-4" @submit.prevent="handleCreatePond">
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
        <p v-else-if="!speciesLoading && !availableSpecies.length" class="text-label-sm text-warning-text mt-1">
          Daftar spesies belum tersedia. Pastikan data spesies sudah dimuat di server.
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
        <AppButton type="button" variant="secondary" :disabled="creating" @click="handleClose">
          Batal
        </AppButton>
        <AppButton
          type="submit"
          variant="primary"
          :loading="creating"
          :disabled="speciesLoading || !availableSpecies.length"
        >
          <AppIcon v-if="!creating" name="add" :size="18" />
          <span>Simpan Kolam</span>
        </AppButton>
      </div>
    </form>
  </AppDialog>
</template>

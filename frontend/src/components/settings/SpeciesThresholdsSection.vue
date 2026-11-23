<script setup>
import { ref } from 'vue';
import { speciesApi } from '@/api/settings';
import { extractApiError } from '@/composables/useCommandRunner';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import AppSkeleton from '@/components/ui/AppSkeleton.vue';
import AppToggle from '@/components/ui/AppToggle.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import ErrorState from '@/components/ui/ErrorState.vue';
import StatusChip from '@/components/ui/StatusChip.vue';

const METRICS = [
  { key: 'ph', label: 'pH Air', unit: 'pH', step: '0.1', min: 0, max: 14 },
  { key: 'water_temp_c', label: 'Suhu Air', unit: '°C', step: '0.5', min: -5, max: 60 },
  { key: 'water_level_cm', label: 'Tinggi Air', unit: 'cm', step: '1', min: 0, max: 1000 },
];

const props = defineProps({
  speciesList: { type: Array, default: () => [] },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
  isAdmin: { type: Boolean, default: false },
});

const emit = defineEmits(['retry', 'updated']);

const editingSpecies = ref(null);
const editIsVerified = ref(false);
const editSourceNote = ref('');
const editRows = ref([]);
const saving = ref(false);
const modalError = ref('');

function thresholdFor(species, metric) {
  return (species.thresholds || []).find((t) => t.metric === metric) || null;
}

function openEdit(species) {
  if (!props.isAdmin) return;
  editingSpecies.value = species;
  editIsVerified.value = Boolean(species.is_verified);
  editSourceNote.value = species.source_note || '';
  editRows.value = METRICS.map((m) => {
    const existing = thresholdFor(species, m.key);
    return {
      metric: m.key,
      label: m.label,
      unit: m.unit,
      step: m.step,
      min: m.min,
      max: m.max,
      crit_min: existing?.crit_min ?? '',
      ideal_min: existing?.ideal_min ?? '',
      ideal_max: existing?.ideal_max ?? '',
      crit_max: existing?.crit_max ?? '',
    };
  });
  modalError.value = '';
}

function parseBound(val) {
  if (val === '' || val === null || val === undefined) return null;
  const num = Number(val);
  return Number.isFinite(num) ? num : NaN;
}

async function saveThresholds() {
  if (!editingSpecies.value || saving.value) return;
  modalError.value = '';

  const payloadRows = [];
  for (const row of editRows.value) {
    const bounds = {
      crit_min: parseBound(row.crit_min),
      ideal_min: parseBound(row.ideal_min),
      ideal_max: parseBound(row.ideal_max),
      crit_max: parseBound(row.crit_max),
    };

    const nonNull = [];
    for (const key of ['crit_min', 'ideal_min', 'ideal_max', 'crit_max']) {
      const val = bounds[key];
      if (Number.isNaN(val)) {
        modalError.value = `Nilai ${row.label} tidak valid.`;
        return;
      }
      if (val !== null) {
        if (val < row.min || val > row.max) {
          modalError.value = `Nilai ${row.label} harus di antara ${row.min} dan ${row.max}.`;
          return;
        }
        nonNull.push(val);
      }
    }

    for (let i = 1; i < nonNull.length; i += 1) {
      if (nonNull[i] < nonNull[i - 1]) {
        modalError.value = `Urutan ambang ${row.label} harus memenuhi: Kritis Min ≤ Ideal Min ≤ Ideal Maks ≤ Kritis Maks.`;
        return;
      }
    }

    payloadRows.push({
      metric: row.metric,
      ...bounds,
    });
  }

  saving.value = true;
  try {
    const res = await speciesApi.updateThresholds(editingSpecies.value.id, {
      is_verified: editIsVerified.value,
      source_note: editSourceNote.value.trim() || null,
      thresholds: payloadRows,
    });
    editingSpecies.value = null;
    emit('updated', res?.data || null);
  } catch (err) {
    modalError.value = extractApiError(err, 'Gagal menyimpan ambang batas spesies.');
  } finally {
    saving.value = false;
  }
}
</script>

<template>
  <AppCard class="space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 border-b border-outline-variant/25">
      <div class="flex items-center gap-2.5">
        <div class="w-10 h-10 rounded-md bg-surface-container text-primary flex items-center justify-center shrink-0">
          <AppIcon name="tune" :size="22" />
        </div>
        <div>
          <h3 class="text-headline-sm font-bold text-on-surface">Profil &amp; Ambang Batas Spesies</h3>
          <p class="text-label-sm text-on-surface-variant">
            Rentang ideal &amp; kritis per metrik (pH, suhu air, tinggi air)
          </p>
        </div>
      </div>

      <span
        v-if="!isAdmin"
        class="self-start sm:self-center px-3 py-1 rounded-full bg-surface-container-low text-on-surface-variant text-label-sm font-semibold"
      >
        Hanya Baca (Admin untuk Ubah)
      </span>
    </div>

    <div v-if="loading && !speciesList.length" class="py-2">
      <AppSkeleton :lines="4" height-class="h-10" />
    </div>

    <ErrorState
      v-else-if="error"
      title="Gagal memuat profil spesies"
      :message="error"
      @retry="emit('retry')"
    />

    <EmptyState
      v-else-if="!speciesList.length"
      icon="phishing"
      title="Belum ada data spesies"
      description="Belum ada profil spesies yang tersedia di sistem."
    />

    <div v-else class="grid grid-cols-1 xl:grid-cols-2 gap-4">
      <div
        v-for="sp in speciesList"
        :key="sp.id"
        class="p-4 rounded-lg bg-surface-container-low/60 border border-outline-variant/30 space-y-3.5"
      >
        <div class="flex items-start justify-between gap-3">
          <div>
            <div class="flex flex-wrap items-center gap-2">
              <h4 class="text-headline-sm font-bold text-on-surface">{{ sp.name }}</h4>
              <StatusChip
                :status="sp.is_verified ? 'normal' : 'warning'"
                :label="sp.is_verified ? 'Terverifikasi' : 'Belum Diverifikasi'"
              />
            </div>
            <p class="text-label-sm text-on-surface-variant mt-0.5">
              {{ sp.source_note || 'Belum ada catatan referensi.' }}
            </p>
          </div>

          <AppButton
            v-if="isAdmin"
            variant="secondary"
            size="sm"
            @click="openEdit(sp)"
          >
            <AppIcon name="edit" :size="16" />
            <span>Ubah Ambang</span>
          </AppButton>
        </div>

        <!-- Unverified Values Banner -->
        <div
          v-if="!sp.is_verified"
          role="status"
          class="p-3 rounded-md bg-warning/15 border border-warning/40 flex items-start gap-2 text-label-sm text-warning-text"
        >
          <AppIcon name="warning" :size="16" class="shrink-0 mt-0.5" />
          <span>
            <strong>Nilai belum diverifikasi:</strong> Ambang bawaan masih berupa placeholder dan perlu diverifikasi terhadap standar referensi tim.
          </span>
        </div>

        <div class="space-y-2">
          <div
            v-for="m in METRICS"
            :key="m.key"
            class="p-3 rounded-md bg-surface-container-lowest border border-outline-variant/25 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-label-sm"
          >
            <span class="font-bold text-on-surface">{{ m.label }} ({{ m.unit }})</span>
            <div v-if="thresholdFor(sp, m.key)" class="flex flex-wrap items-center gap-x-4 gap-y-1 tnum">
              <span class="text-primary font-semibold">
                Ideal: {{ thresholdFor(sp, m.key).ideal_min ?? '—' }} – {{ thresholdFor(sp, m.key).ideal_max ?? '—' }}
              </span>
              <span class="text-on-surface-variant">
                Kritis: {{ thresholdFor(sp, m.key).crit_min ?? '—' }} – {{ thresholdFor(sp, m.key).crit_max ?? '—' }}
              </span>
            </div>
            <span v-else class="text-on-surface-variant">Belum diatur</span>
          </div>
        </div>
      </div>
    </div>

    <!-- Admin-only Threshold Editor Modal -->
    <AppDialog
      :open="Boolean(editingSpecies)"
      :title="`Edit Ambang · ${editingSpecies?.name || ''}`"
      @close="editingSpecies = null"
    >
      <form class="space-y-4" @submit.prevent="saveThresholds">
        <div class="flex items-center justify-between p-3 rounded-md bg-surface-container-low border border-outline-variant/25">
          <div>
            <p class="text-label-md font-semibold text-on-surface">Status Verifikasi</p>
            <p class="text-label-sm text-on-surface-variant">
              Tandai apabila angka ambang sudah diverifikasi dari sumber resmi.
            </p>
          </div>
          <AppToggle v-model="editIsVerified" label="Status verifikasi ambang" />
        </div>

        <div>
          <label for="sp-source-note" class="block text-label-md font-semibold text-on-surface mb-1">
            Catatan Sumber / Referensi
          </label>
          <input
            id="sp-source-note"
            v-model="editSourceNote"
            type="text"
            maxlength="500"
            placeholder="Contoh: Referensi budidaya perikanan..."
            class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
          />
        </div>

        <div
          v-for="row in editRows"
          :key="row.metric"
          class="p-3 rounded-md bg-surface-container-low border border-outline-variant/25 space-y-2.5"
        >
          <p class="text-label-md font-bold text-on-surface">{{ row.label }} ({{ row.unit }})</p>
          <div class="grid grid-cols-2 gap-2.5">
            <div>
              <label :for="`sp-${row.metric}-crit-min`" class="block text-label-sm text-on-surface-variant mb-1">Kritis Min</label>
              <input
                :id="`sp-${row.metric}-crit-min`"
                v-model="row.crit_min"
                type="number"
                :step="row.step"
                :min="row.min"
                :max="row.max"
                class="w-full min-h-[44px] md:h-9 px-2.5 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface tnum"
              />
            </div>
            <div>
              <label :for="`sp-${row.metric}-ideal-min`" class="block text-label-sm text-on-surface-variant mb-1">Ideal Min</label>
              <input
                :id="`sp-${row.metric}-ideal-min`"
                v-model="row.ideal_min"
                type="number"
                :step="row.step"
                :min="row.min"
                :max="row.max"
                class="w-full min-h-[44px] md:h-9 px-2.5 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface tnum"
              />
            </div>
            <div>
              <label :for="`sp-${row.metric}-ideal-max`" class="block text-label-sm text-on-surface-variant mb-1">Ideal Maks</label>
              <input
                :id="`sp-${row.metric}-ideal-max`"
                v-model="row.ideal_max"
                type="number"
                :step="row.step"
                :min="row.min"
                :max="row.max"
                class="w-full min-h-[44px] md:h-9 px-2.5 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface tnum"
              />
            </div>
            <div>
              <label :for="`sp-${row.metric}-crit-max`" class="block text-label-sm text-on-surface-variant mb-1">Kritis Maks</label>
              <input
                :id="`sp-${row.metric}-crit-max`"
                v-model="row.crit_max"
                type="number"
                :step="row.step"
                :min="row.min"
                :max="row.max"
                class="w-full min-h-[44px] md:h-9 px-2.5 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface tnum"
              />
            </div>
          </div>
        </div>

        <p v-if="modalError" class="text-label-sm text-danger font-medium">{{ modalError }}</p>

        <div class="flex justify-end gap-2 pt-2">
          <AppButton type="button" variant="secondary" @click="editingSpecies = null">
            Batal
          </AppButton>
          <AppButton type="submit" variant="primary" :loading="saving">
            <AppIcon name="save" :size="16" />
            <span>Simpan Ambang</span>
          </AppButton>
        </div>
      </form>
    </AppDialog>
  </AppCard>
</template>

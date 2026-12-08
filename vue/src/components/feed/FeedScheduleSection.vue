<script setup>
import { computed, ref } from 'vue';
import { controlApi } from '@/api/control';
import { extractApiError } from '@/composables/useCommandRunner';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import AppSkeleton from '@/components/ui/AppSkeleton.vue';
import AppToggle from '@/components/ui/AppToggle.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import ErrorState from '@/components/ui/ErrorState.vue';

const props = defineProps({
  pond: { type: Object, required: true },
  schedules: { type: Array, default: () => [] },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
});

const emit = defineEmits(['changed', 'retry']);

const DAYS = [
  { bit: 1, short: 'Sen', full: 'Senin' },
  { bit: 2, short: 'Sel', full: 'Selasa' },
  { bit: 4, short: 'Rab', full: 'Rabu' },
  { bit: 8, short: 'Kam', full: 'Kamis' },
  { bit: 16, short: 'Jum', full: 'Jumat' },
  { bit: 32, short: 'Sab', full: 'Sabtu' },
  { bit: 64, short: 'Min', full: 'Minggu' },
];

const maxDuration = computed(() => Math.max(1, Number(props.pond.feed_max_duration_s) || 15));
const isCalibrated = computed(
  () => props.pond.grams_per_second !== null && Number(props.pond.grams_per_second) > 0,
);

const formModalOpen = ref(false);
const editingId = ref(null);
const formTime = ref('07:30');
const formDuration = ref(3);
const formDaysMask = ref(127);
const formActive = ref(true);
const formSaving = ref(false);
const formError = ref('');

const deleteTarget = ref(null);
const deleting = ref(false);
const togglingIds = ref(new Set());
const actionError = ref('');

function getWibNowInfo() {
  const parts = new Intl.DateTimeFormat('en-GB', {
    timeZone: 'Asia/Jakarta',
    weekday: 'short',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false,
  }).formatToParts(new Date());

  const map = Object.fromEntries(parts.map((p) => [p.type, p.value]));
  const weekdayBits = { Mon: 1, Tue: 2, Wed: 4, Thu: 8, Fri: 16, Sat: 32, Sun: 64 };
  return {
    dayBit: weekdayBits[map.weekday] || 1,
    hhmm: `${map.hour}:${map.minute}`,
  };
}

const nextScheduleId = computed(() => {
  const active = props.schedules.filter((s) => s.is_active);
  if (!active.length) return null;
  const { dayBit, hhmm } = getWibNowInfo();
  const todayRemaining = active
    .filter((s) => (s.days_mask & dayBit) !== 0 && s.time > hhmm)
    .sort((a, b) => a.time.localeCompare(b.time));
  if (todayRemaining.length) return todayRemaining[0].id;
  return null;
});

function formatDaysMask(mask) {
  if (mask === 127) return 'Setiap Hari';
  if (mask === 31) return 'Senin – Jumat';
  if (mask === 96) return 'Akhir Pekan';
  if (mask === 0) return 'Tidak ada hari dipilih';
  return DAYS.filter((d) => (mask & d.bit) !== 0)
    .map((d) => d.short)
    .join(', ');
}

function estimateGramsText(durationS) {
  if (!isCalibrated.value) return '';
  const g = Number(durationS) * Number(props.pond.grams_per_second);
  if (!Number.isFinite(g) || g <= 0) return '';
  const rounded = g >= 100 ? Math.round(g) : Number(g.toFixed(1));
  return `± ${rounded} g (setelah kalibrasi)`;
}

function openCreate() {
  editingId.value = null;
  formTime.value = '07:30';
  formDuration.value = Math.min(3, maxDuration.value);
  formDaysMask.value = 127;
  formActive.value = true;
  formError.value = '';
  formModalOpen.value = true;
}

function openEdit(schedule) {
  editingId.value = schedule.id;
  formTime.value = schedule.time;
  formDuration.value = Math.min(Number(schedule.duration_s) || 1, maxDuration.value);
  formDaysMask.value = Number(schedule.days_mask ?? 127);
  formActive.value = Boolean(schedule.is_active);
  formError.value = '';
  formModalOpen.value = true;
}

function toggleDayBit(bit) {
  formDaysMask.value ^= bit;
}

async function submitSchedule() {
  if (formSaving.value) return;
  formError.value = '';

  if (!/^\d{2}:\d{2}$/.test(formTime.value)) {
    formError.value = 'Format waktu harus JJ:MM (contoh 07:30).';
    return;
  }
  const dur = Math.round(Number(formDuration.value));
  if (!Number.isInteger(dur) || dur < 1 || dur > maxDuration.value) {
    formError.value = `Durasi bukaan harus antara 1 dan ${maxDuration.value} detik.`;
    return;
  }
  if (formDaysMask.value === 0) {
    formError.value = 'Pilih minimal satu hari aktif.';
    return;
  }

  const payload = {
    time: formTime.value,
    duration_s: dur,
    days_mask: formDaysMask.value,
    is_active: formActive.value,
  };

  formSaving.value = true;
  try {
    if (editingId.value) {
      await controlApi.updateFeedSchedule(props.pond.id, editingId.value, payload);
    } else {
      await controlApi.createFeedSchedule(props.pond.id, payload);
    }
    formModalOpen.value = false;
    emit('changed');
  } catch (err) {
    formError.value = extractApiError(err, 'Gagal menyimpan jadwal pakan.');
  } finally {
    formSaving.value = false;
  }
}

async function handleToggleActive(schedule, nextVal) {
  if (togglingIds.value.has(schedule.id)) return;
  actionError.value = '';
  const nextSet = new Set(togglingIds.value);
  nextSet.add(schedule.id);
  togglingIds.value = nextSet;

  try {
    await controlApi.updateFeedSchedule(props.pond.id, schedule.id, { is_active: nextVal });
    emit('changed');
  } catch (err) {
    actionError.value = extractApiError(err, 'Gagal memperbarui status jadwal.');
  } finally {
    const cleaned = new Set(togglingIds.value);
    cleaned.delete(schedule.id);
    togglingIds.value = cleaned;
  }
}

async function confirmDelete() {
  if (!deleteTarget.value || deleting.value) return;
  deleting.value = true;
  actionError.value = '';
  try {
    await controlApi.deleteFeedSchedule(props.pond.id, deleteTarget.value.id);
    deleteTarget.value = null;
    emit('changed');
  } catch (err) {
    actionError.value = extractApiError(err, 'Gagal menghapus jadwal pakan.');
  } finally {
    deleting.value = false;
  }
}
</script>

<template>
  <AppCard class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-2.5">
        <div class="w-9 h-9 rounded-md bg-surface-container text-primary flex items-center justify-center shrink-0">
          <AppIcon name="alarm" :size="20" />
        </div>
        <div>
          <h3 class="text-headline-sm font-bold text-on-surface">Jadwal Pakan Otomatis</h3>
          <p class="text-label-sm text-on-surface-variant">
            Disinkronkan ke ESP32 (tetap berjalan lokal saat WiFi terputus)
          </p>
        </div>
      </div>

      <AppButton variant="primary" size="sm" @click="openCreate">
        <AppIcon name="add" :size="18" />
        <span>Tambah Jadwal</span>
      </AppButton>
    </div>

    <p v-if="actionError" class="text-label-sm text-danger font-medium">{{ actionError }}</p>

    <div v-if="loading && !schedules.length" class="py-2">
      <AppSkeleton :lines="3" height-class="h-12" />
    </div>

    <ErrorState
      v-else-if="error"
      title="Gagal memuat jadwal pakan"
      :message="error"
      @retry="emit('retry')"
    />

    <EmptyState
      v-else-if="!schedules.length"
      icon="edit_calendar"
      title="Belum ada jadwal pakan"
      description="Tambahkan jadwal harian agar servo gerbang pakan bekerja otomatis sesuai waktu WIB."
    >
      <template #action>
        <AppButton variant="primary" size="sm" @click="openCreate">
          <AppIcon name="add" :size="16" />
          <span>Tambah Jadwal Pertama</span>
        </AppButton>
      </template>
    </EmptyState>

    <div v-else class="space-y-2.5">
      <div
        v-for="item in schedules"
        :key="item.id"
        class="p-3.5 rounded-md border transition-colors flex flex-col sm:flex-row sm:items-center justify-between gap-3"
        :class="
          item.id === nextScheduleId
            ? 'bg-primary-fixed/25 border-primary-container'
            : item.is_active
              ? 'bg-surface-container-low border-outline-variant/25'
              : 'bg-surface-container-low/40 border-outline-variant/20 opacity-75'
        "
      >
        <div class="flex items-start gap-3 min-w-0">
          <div
            class="w-10 h-10 rounded-md flex items-center justify-center shrink-0 mt-0.5"
            :class="
              item.id === nextScheduleId
                ? 'bg-primary-container text-on-primary'
                : 'bg-surface-container-lowest text-primary border border-outline-variant/25'
            "
          >
            <AppIcon :name="item.id === nextScheduleId ? 'hourglass_top' : 'schedule'" :size="20" />
          </div>

          <div class="min-w-0">
            <div class="flex flex-wrap items-center gap-2">
              <span class="text-headline-sm font-bold text-on-surface tnum">{{ item.time }} WIB</span>
              <span
                v-if="item.id === nextScheduleId"
                class="px-2 py-0.5 rounded-full bg-primary-container text-on-primary text-[11px] font-bold uppercase tracking-wide"
              >
                Berikutnya
              </span>
              <span
                v-else-if="!item.is_active"
                class="px-2 py-0.5 rounded-full bg-surface-container text-on-surface-variant text-[11px] font-semibold"
              >
                Nonaktif
              </span>
            </div>

            <p class="text-body-sm text-on-surface mt-0.5 tnum">
              Durasi: <strong>{{ item.duration_s }} detik</strong>
              <span v-if="isCalibrated" class="text-secondary font-medium">
                · {{ estimateGramsText(item.duration_s) }}
              </span>
            </p>
            <p class="text-label-sm text-on-surface-variant mt-0.5">
              {{ formatDaysMask(item.days_mask) }}
            </p>
          </div>
        </div>

        <div class="flex items-center justify-end gap-2 shrink-0 pt-2 sm:pt-0 border-t sm:border-t-0 border-outline-variant/20">
          <AppToggle
            :model-value="item.is_active"
            :disabled="togglingIds.has(item.id)"
            :label="`Aktifkan jadwal ${item.time}`"
            @update:model-value="handleToggleActive(item, $event)"
          />

          <button
            type="button"
            aria-label="Edit jadwal"
            title="Edit Jadwal"
            class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-md text-on-surface-variant hover:bg-surface-container hover:text-primary transition-colors"
            @click="openEdit(item)"
          >
            <AppIcon name="edit" :size="18" />
          </button>

          <button
            type="button"
            aria-label="Hapus jadwal"
            title="Hapus Jadwal"
            class="min-w-[44px] min-h-[44px] flex items-center justify-center rounded-md text-on-surface-variant hover:bg-danger/10 hover:text-danger transition-colors"
            @click="deleteTarget = item"
          >
            <AppIcon name="delete" :size="18" />
          </button>
        </div>
      </div>
    </div>

    <!-- Create / Edit Modal (Bottom Sheet on mobile) -->
    <AppDialog
      :open="formModalOpen"
      :title="editingId ? 'Edit Jadwal Pakan' : 'Tambah Jadwal Pakan'"
      @close="formModalOpen = false"
    >
      <form class="space-y-4" @submit.prevent="submitSchedule">
        <div>
          <label for="sched-time" class="block text-label-md font-semibold text-on-surface mb-1.5">
            Waktu Eksekusi (WIB)
          </label>
          <input
            id="sched-time"
            v-model="formTime"
            type="time"
            required
            class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-md text-on-surface tnum focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
          />
        </div>

        <div>
          <div class="flex items-center justify-between mb-1.5">
            <label for="sched-duration" class="text-label-md font-semibold text-on-surface">
              Durasi Bukaan Pintu (detik)
            </label>
            <span class="text-label-sm text-on-surface-variant tnum">Maks {{ maxDuration }} dtk</span>
          </div>
          <div class="flex items-center gap-3">
            <input
              v-model.number="formDuration"
              type="range"
              min="1"
              :max="maxDuration"
              step="1"
              aria-label="Slider durasi jadwal pakan"
              class="flex-1 min-w-0 h-2 bg-surface-container-highest rounded-lg appearance-none cursor-pointer accent-primary"
            />
            <input
              id="sched-duration"
              v-model.number="formDuration"
              type="number"
              min="1"
              :max="maxDuration"
              step="1"
              required
              class="w-20 h-10 px-2.5 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm font-semibold text-on-surface text-center tnum focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
            />
          </div>
          <p v-if="isCalibrated" class="text-label-sm text-secondary font-medium mt-1 tnum">
            Estimasi: {{ estimateGramsText(formDuration) }}
          </p>
          <p v-else class="text-label-sm text-on-surface-variant mt-1">
            Belum dikalibrasi (hanya durasi detik).
          </p>
        </div>

        <div class="space-y-2">
          <span class="block text-label-md font-semibold text-on-surface">Hari Aktif</span>
          <div class="flex flex-wrap gap-1.5">
            <button
              type="button"
              class="min-h-[44px] md:min-h-[34px] px-3 py-1 rounded text-label-sm font-semibold border transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
              :class="
                formDaysMask === 127
                  ? 'bg-primary-container text-on-primary border-primary-container'
                  : 'bg-surface-container-low text-on-surface-variant border-outline-variant/40'
              "
              @click="formDaysMask = 127"
            >
              Setiap Hari
            </button>
            <button
              type="button"
              class="min-h-[44px] md:min-h-[34px] px-3 py-1 rounded text-label-sm font-semibold border transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
              :class="
                formDaysMask === 31
                  ? 'bg-primary-container text-on-primary border-primary-container'
                  : 'bg-surface-container-low text-on-surface-variant border-outline-variant/40'
              "
              @click="formDaysMask = 31"
            >
              Senin – Jumat
            </button>
            <button
              type="button"
              class="min-h-[44px] md:min-h-[34px] px-3 py-1 rounded text-label-sm font-semibold border transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
              :class="
                formDaysMask === 96
                  ? 'bg-primary-container text-on-primary border-primary-container'
                  : 'bg-surface-container-low text-on-surface-variant border-outline-variant/40'
              "
              @click="formDaysMask = 96"
            >
              Akhir Pekan
            </button>
          </div>

          <div class="grid grid-cols-7 gap-1.5 pt-1">
            <button
              v-for="day in DAYS"
              :key="day.bit"
              type="button"
              class="min-h-[44px] md:min-h-[40px] rounded text-label-sm font-semibold border transition-colors focus:outline-none focus-visible:ring-2 focus-visible:ring-primary"
              :class="
                (formDaysMask & day.bit) !== 0
                  ? 'bg-secondary-fixed text-primary border-primary-container'
                  : 'bg-surface-container-lowest text-on-surface-variant border-outline-variant/40'
              "
              @click="toggleDayBit(day.bit)"
            >
              {{ day.short }}
            </button>
          </div>
        </div>

        <div class="flex items-center justify-between p-3 rounded-md bg-surface-container-low border border-outline-variant/25">
          <div>
            <p class="text-label-md font-semibold text-on-surface">Aktifkan Jadwal</p>
            <p class="text-label-sm text-on-surface-variant">Jadwal langsung disinkronkan ke ESP32.</p>
          </div>
          <AppToggle v-model="formActive" label="Aktifkan jadwal" />
        </div>

        <p v-if="formError" class="text-label-sm text-danger font-medium">{{ formError }}</p>

        <div class="flex justify-end gap-2 pt-2">
          <AppButton type="button" variant="secondary" @click="formModalOpen = false">
            Batal
          </AppButton>
          <AppButton type="submit" variant="primary" :loading="formSaving">
            <AppIcon name="save" :size="16" />
            <span>{{ editingId ? 'Simpan Perubahan' : 'Simpan Jadwal' }}</span>
          </AppButton>
        </div>
      </form>
    </AppDialog>

    <!-- Delete Confirmation Modal -->
    <AppDialog
      :open="Boolean(deleteTarget)"
      title="Hapus Jadwal Pakan"
      @close="deleteTarget = null"
    >
      <p class="text-body-sm text-on-surface">
        Apakah Anda yakin ingin menghapus jadwal pakan pukul
        <strong class="tnum">{{ deleteTarget?.time }} WIB</strong>
        ({{ deleteTarget?.duration_s }} detik)?
      </p>

      <template #footer>
        <AppButton variant="secondary" @click="deleteTarget = null">Batal</AppButton>
        <AppButton variant="danger" :loading="deleting" @click="confirmDelete">
          <AppIcon name="delete" :size="16" />
          <span>Hapus Jadwal</span>
        </AppButton>
      </template>
    </AppDialog>
  </AppCard>
</template>

<script setup>
import { ref } from 'vue';
import { devicesApi } from '@/api/settings';
import { extractApiError } from '@/composables/useCommandRunner';
import { formatRelativeTime, formatWibDateTime } from '@/composables/useFormat';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import AppSkeleton from '@/components/ui/AppSkeleton.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import ErrorState from '@/components/ui/ErrorState.vue';
import StatusChip from '@/components/ui/StatusChip.vue';

const props = defineProps({
  devices: { type: Array, default: () => [] },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
  isAdmin: { type: Boolean, default: false },
});

const emit = defineEmits(['retry', 'changed']);

const createOpen = ref(false);
const createUid = ref('');
const createName = ref('');
const createSaving = ref(false);
const createError = ref('');

const rotateTarget = ref(null);
const rotating = ref(false);
const rotateError = ref('');

const revealedToken = ref('');
const revealedDeviceName = ref('');
const copied = ref(false);

function openCreate() {
  if (!props.isAdmin) return;
  createUid.value = '';
  createName.value = '';
  createError.value = '';
  createOpen.value = true;
}

async function submitCreate() {
  if (!props.isAdmin || createSaving.value) return;
  createError.value = '';

  const uid = createUid.value.trim();
  const name = createName.value.trim();
  if (!uid || !/^[A-Za-z0-9_-]+$/.test(uid)) {
    createError.value = 'UID hanya boleh berisi huruf, angka, tanda hubung (-), atau garis bawah (_).';
    return;
  }
  if (!name) {
    createError.value = 'Nama perangkat wajib diisi.';
    return;
  }

  createSaving.value = true;
  try {
    const res = await devicesApi.create({ uid, name });
    createOpen.value = false;
    revealedDeviceName.value = res?.data?.name || name;
    revealedToken.value = res?.token || '';
    copied.value = false;
    emit('changed');
  } catch (err) {
    createError.value = extractApiError(err, 'Gagal menambahkan perangkat.');
  } finally {
    createSaving.value = false;
  }
}

function openRotate(device) {
  if (!props.isAdmin) return;
  rotateTarget.value = device;
  rotateError.value = '';
}

async function confirmRotate() {
  if (!props.isAdmin || !rotateTarget.value || rotating.value) return;
  rotating.value = true;
  rotateError.value = '';
  try {
    const res = await devicesApi.rotateToken(rotateTarget.value.id);
    const devName = res?.data?.name || rotateTarget.value.name;
    rotateTarget.value = null;
    revealedDeviceName.value = devName;
    revealedToken.value = res?.token || '';
    copied.value = false;
    emit('changed');
  } catch (err) {
    rotateError.value = extractApiError(err, 'Gagal merotasi token perangkat.');
  } finally {
    rotating.value = false;
  }
}

async function copyToken() {
  if (!revealedToken.value || typeof navigator === 'undefined' || !navigator.clipboard) return;
  try {
    await navigator.clipboard.writeText(revealedToken.value);
    copied.value = true;
  } catch {
    copied.value = false;
  }
}

function closeTokenModal() {
  revealedToken.value = '';
  revealedDeviceName.value = '';
  copied.value = false;
}
</script>

<template>
  <AppCard class="space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-outline-variant/25">
      <div class="flex items-center gap-2.5">
        <div class="w-10 h-10 rounded-md bg-surface-container text-primary flex items-center justify-center shrink-0">
          <AppIcon name="router" :size="22" />
        </div>
        <div>
          <h3 class="text-headline-sm font-bold text-on-surface">Daftar Perangkat IoT (ESP32)</h3>
          <p class="text-label-sm text-on-surface-variant">
            Status koneksi, terakhir terlihat (WIB), firmware, dan manajemen token perangkat
          </p>
        </div>
      </div>

      <AppButton v-if="isAdmin" variant="primary" size="sm" @click="openCreate">
        <AppIcon name="add" :size="18" />
        <span>Tambah Perangkat</span>
      </AppButton>
    </div>

    <div v-if="loading && !devices.length" class="py-2">
      <AppSkeleton :lines="3" height-class="h-12" />
    </div>

    <ErrorState
      v-else-if="error"
      title="Gagal memuat daftar perangkat"
      :message="error"
      @retry="emit('retry')"
    />

    <EmptyState
      v-else-if="!devices.length"
      icon="developer_board"
      title="Belum ada perangkat terdaftar"
      description="Belum ada perangkat ESP32 yang terdaftar atau terhubung ke kolam Anda."
    />

    <div v-else class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <div
        v-for="device in devices"
        :key="device.id"
        class="p-4 rounded-lg bg-surface-container-low/60 border border-outline-variant/30 flex flex-col justify-between space-y-3"
      >
        <div class="space-y-3">
          <div class="flex items-start justify-between gap-2">
            <div class="min-w-0">
              <h4 class="text-label-lg font-bold text-on-surface truncate">{{ device.name }}</h4>
              <p class="text-label-sm text-on-surface-variant font-mono truncate">
                UID: {{ device.uid }}
                <template v-if="device.pond_name"> · {{ device.pond_name }}</template>
              </p>
            </div>
            <StatusChip :status="device.is_online ? 'online' : 'offline'" />
          </div>

          <div class="p-3 rounded-md bg-surface-container-lowest border border-outline-variant/20 space-y-1.5 text-label-sm">
            <div class="flex items-center justify-between gap-2">
              <span class="text-on-surface-variant">Terakhir Terlihat</span>
              <span class="font-semibold text-on-surface tnum text-right">
                <template v-if="device.last_seen_at">
                  {{ formatWibDateTime(device.last_seen_at) }}
                  <span class="text-on-surface-variant font-normal">({{ formatRelativeTime(device.last_seen_at) }})</span>
                </template>
                <template v-else>Belum pernah terhubung</template>
              </span>
            </div>

            <div class="flex items-center justify-between gap-2">
              <span class="text-on-surface-variant">Firmware / RSSI</span>
              <span class="font-medium text-on-surface tnum">
                {{ device.firmware || '—' }}
                <template v-if="device.rssi !== null && device.rssi !== undefined">
                  · {{ device.rssi }} dBm
                </template>
              </span>
            </div>

            <div class="flex items-center justify-between gap-2">
              <span class="text-on-surface-variant">Versi Konfigurasi</span>
              <span class="font-semibold text-primary tnum">v{{ device.config_version ?? 1 }}</span>
            </div>
          </div>
        </div>

        <div v-if="isAdmin" class="pt-1">
          <AppButton variant="secondary" size="sm" block @click="openRotate(device)">
            <AppIcon name="restart_alt" :size="16" />
            <span>Rotasi Token</span>
          </AppButton>
        </div>
      </div>
    </div>

    <!-- Admin: Create Device Modal -->
    <AppDialog
      v-if="isAdmin"
      :open="createOpen"
      title="Tambah Perangkat ESP32"
      @close="createOpen = false"
    >
      <form class="space-y-4" @submit.prevent="submitCreate">
        <div>
          <label for="dev-uid" class="block text-label-md font-semibold text-on-surface mb-1">
            UID Perangkat
          </label>
          <input
            id="dev-uid"
            v-model="createUid"
            type="text"
            maxlength="64"
            required
            placeholder="Contoh: tm-nila-02"
            class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm font-mono text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
          />
          <p class="text-label-sm text-on-surface-variant mt-1">
            Hanya huruf, angka, tanda hubung (-), atau garis bawah (_).
          </p>
        </div>

        <div>
          <label for="dev-name" class="block text-label-md font-semibold text-on-surface mb-1">
            Nama Perangkat
          </label>
          <input
            id="dev-name"
            v-model="createName"
            type="text"
            maxlength="100"
            required
            placeholder="Contoh: ESP32 Kolam Nila 2"
            class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
          />
        </div>

        <p v-if="createError" class="text-label-sm text-danger font-medium">{{ createError }}</p>

        <div class="flex justify-end gap-2 pt-2">
          <AppButton type="button" variant="secondary" @click="createOpen = false">Batal</AppButton>
          <AppButton type="submit" variant="primary" :loading="createSaving">
            <AppIcon name="add" :size="16" />
            <span>Buat Perangkat</span>
          </AppButton>
        </div>
      </form>
    </AppDialog>

    <!-- Admin: Rotate Token Confirmation -->
    <AppDialog
      v-if="isAdmin"
      :open="Boolean(rotateTarget)"
      title="Rotasi Token Perangkat"
      @close="rotateTarget = null"
    >
      <div class="space-y-3 text-body-sm text-on-surface">
        <p>
          Anda akan membuat token baru untuk perangkat
          <strong>{{ rotateTarget?.name }}</strong> (<code class="font-mono">{{ rotateTarget?.uid }}</code>).
        </p>
        <p class="text-danger font-medium">
          Token lama akan segera tidak berlaku. Pastikan Anda memperbarui konfigurasi perangkat setelah rotasi.
        </p>
        <p v-if="rotateError" class="text-label-sm text-danger font-medium">{{ rotateError }}</p>
      </div>

      <template #footer>
        <AppButton variant="secondary" @click="rotateTarget = null">Batal</AppButton>
        <AppButton variant="danger" :loading="rotating" @click="confirmRotate">
          <AppIcon name="restart_alt" :size="16" />
          <span>Ya, Rotasi Token</span>
        </AppButton>
      </template>
    </AppDialog>

    <!-- Admin: One-Time Token Reveal Modal -->
    <AppDialog
      v-if="isAdmin"
      :open="Boolean(revealedToken)"
      title="Token Perangkat (Tampil Sekali)"
      @close="closeTokenModal"
    >
      <div class="space-y-3">
        <div class="p-3 rounded-md bg-warning/15 border border-warning/40 flex items-start gap-2 text-label-sm text-warning-text">
          <AppIcon name="warning" :size="18" class="shrink-0 mt-0.5" />
          <span>
            Salin dan simpan token untuk <strong>{{ revealedDeviceName }}</strong> sekarang. Token ini hanya ditampilkan satu kali dan tidak dapat dilihat lagi setelah jendela ini ditutup.
          </span>
        </div>

        <div class="p-3 rounded-md bg-surface-container-low border border-outline-variant/40 font-mono text-body-sm text-on-surface break-all select-all">
          {{ revealedToken }}
        </div>

        <p v-if="copied" class="text-label-sm text-nominal font-semibold">
          Token berhasil disalin ke clipboard.
        </p>
      </div>

      <template #footer>
        <AppButton variant="secondary" @click="copyToken">
          <span>{{ copied ? 'Tersalin' : 'Salin Token' }}</span>
        </AppButton>
        <AppButton variant="primary" @click="closeTokenModal">Selesai</AppButton>
      </template>
    </AppDialog>
  </AppCard>
</template>

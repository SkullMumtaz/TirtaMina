<script setup>
import { computed, ref, watch } from 'vue';
import { pondsApi } from '@/api/ponds';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import AppSkeleton from '@/components/ui/AppSkeleton.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import ErrorState from '@/components/ui/ErrorState.vue';

const props = defineProps({
  pondId: {
    type: [Number, String],
    required: true,
  },
  pondName: {
    type: String,
    default: 'Kolam',
  },
});

const logs = ref([]);
const summary = ref({
  total_harvests: 0,
  total_fish_count: 0,
  total_weight_kg: 0,
  total_revenue: 0,
});

const loading = ref(false);
const error = ref('');
const showForm = ref(false);
const submitting = ref(false);
const formError = ref('');
const deletingId = ref(null);

const todayStr = new Date().toISOString().slice(0, 10);
const form = ref({
  harvested_at: todayStr,
  fish_count: '',
  total_weight_kg: '',
  price_per_kg: '',
  buyer_name: '',
  notes: '',
});

const estimatedRevenue = computed(() => {
  const weight = Number(form.value.total_weight_kg) || 0;
  const price = Number(form.value.price_per_kg) || 0;
  return Math.round(weight * price);
});

function formatRupiah(amount) {
  return new Intl.NumberFormat('id-ID', {
    style: 'currency',
    currency: 'IDR',
    maximumFractionDigits: 0,
  }).format(Number(amount) || 0);
}

function formatNumber(val, decimals = 0) {
  return new Intl.NumberFormat('id-ID', {
    minimumFractionDigits: decimals,
    maximumFractionDigits: decimals,
  }).format(Number(val) || 0);
}

function formatDateId(dateStr) {
  if (!dateStr) return '—';
  const d = new Date(dateStr);
  if (Number.isNaN(d.getTime())) return dateStr;
  return d.toLocaleDateString('id-ID', {
    day: '2-digit',
    month: 'short',
    year: 'numeric',
  });
}

async function fetchLogs() {
  if (!props.pondId) return;
  loading.value = true;
  error.value = '';
  try {
    const res = await pondsApi.getHarvestLogs(props.pondId);
    logs.value = res.data || [];
    if (res.summary) {
      summary.value = res.summary;
    }
  } catch (err) {
    error.value = err?.message || 'Gagal memuat catatan panen.';
  } finally {
    loading.value = false;
  }
}

function resetForm() {
  form.value = {
    harvested_at: todayStr,
    fish_count: '',
    total_weight_kg: '',
    price_per_kg: '',
    buyer_name: '',
    notes: '',
  };
  formError.value = '';
}

async function handleSubmit() {
  formError.value = '';
  if (!form.value.harvested_at || !form.value.total_weight_kg || form.value.price_per_kg === '') {
    formError.value = 'Tanggal panen, total berat (kg), dan harga per kg wajib diisi.';
    return;
  }

  submitting.value = true;
  try {
    await pondsApi.createHarvestLog(props.pondId, {
      harvested_at: form.value.harvested_at,
      fish_count: form.value.fish_count ? Number(form.value.fish_count) : null,
      total_weight_kg: Number(form.value.total_weight_kg),
      price_per_kg: Number(form.value.price_per_kg),
      buyer_name: form.value.buyer_name.trim() || null,
      notes: form.value.notes.trim() || null,
    });
    resetForm();
    showForm.value = false;
    await fetchLogs();
  } catch (err) {
    formError.value = err?.message || 'Gagal menyimpan catatan panen.';
  } finally {
    submitting.value = false;
  }
}

async function handleDelete(log) {
  if (deletingId.value) return;
  if (!window.confirm(`Hapus catatan panen tanggal ${formatDateId(log.harvested_at)}?`)) return;

  deletingId.value = log.id;
  try {
    await pondsApi.deleteHarvestLog(props.pondId, log.id);
    await fetchLogs();
  } catch (err) {
    error.value = err?.message || 'Gagal menghapus catatan panen.';
  } finally {
    deletingId.value = null;
  }
}

watch(
  () => props.pondId,
  () => {
    showForm.value = false;
    fetchLogs();
  },
  { immediate: true },
);
</script>
<template>
  <AppCard class="space-y-5">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
      <div>
        <h3 class="text-headline-sm font-bold text-on-surface">
          Catatan Panen &amp; Ikan Terjual
        </h3>
        <p class="text-body-sm text-on-surface-variant">
          Rekap hasil panen, jumlah ekor terjual, dan estimasi pendapatan {{ pondName }}
        </p>
      </div>

      <AppButton
        :variant="showForm ? 'secondary' : 'primary'"
        size="sm"
        @click="showForm = !showForm; if (showForm) formError = ''"
      >
        <AppIcon :name="showForm ? 'close' : 'add'" :size="18" />
        <span>{{ showForm ? 'Tutup Form' : 'Catat Panen' }}</span>
      </AppButton>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
      <div class="p-3.5 rounded-md bg-surface-container-low border border-outline-variant/25">
        <span class="text-label-sm text-on-surface-variant block">Total Berat Terjual</span>
        <span class="text-headline-md font-bold text-on-surface tnum mt-1 block">
          {{ formatNumber(summary.total_weight_kg, 1) }} <span class="text-body-sm font-normal">kg</span>
        </span>
        <span class="text-label-sm text-secondary mt-0.5 block">
          Dari {{ summary.total_harvests }} kali panen
        </span>
      </div>

      <div class="p-3.5 rounded-md bg-surface-container-low border border-outline-variant/25">
        <span class="text-label-sm text-on-surface-variant block">Total Ikan Terjual</span>
        <span class="text-headline-md font-bold text-on-surface tnum mt-1 block">
          {{ formatNumber(summary.total_fish_count) }} <span class="text-body-sm font-normal">ekor</span>
        </span>
        <span class="text-label-sm text-on-surface-variant mt-0.5 block">
          Akumulasi penjualan tercatat
        </span>
      </div>

      <div class="p-3.5 rounded-md bg-secondary-container/40 border border-secondary-fixed-dim/40">
        <span class="text-label-sm text-on-surface-variant block">Total Pendapatan</span>
        <span class="text-headline-md font-bold text-primary tnum mt-1 block">
          {{ formatRupiah(summary.total_revenue) }}
        </span>
        <span class="text-label-sm text-nominal font-medium mt-0.5 block">
          Otomatis dihitung dari berat × harga
        </span>
      </div>
    </div>

    <form
      v-if="showForm"
      class="p-4 rounded-lg bg-surface-container-low border border-primary/25 space-y-4"
      @submit.prevent="handleSubmit"
    >
      <div class="flex items-center justify-between border-b border-outline-variant/25 pb-2.5">
        <h4 class="text-label-lg font-bold text-primary">Input Catatan Panen Baru</h4>
        <span class="text-label-sm font-semibold text-on-surface tnum">
          Estimasi Total: <strong class="text-primary">{{ formatRupiah(estimatedRevenue) }}</strong>
        </span>
      </div>

      <div
        v-if="formError"
        role="alert"
        class="p-3 rounded bg-danger/10 border border-danger/30 text-body-sm text-danger"
      >
        {{ formError }}
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
        <div>
          <label class="block text-label-sm font-semibold text-on-surface mb-1">
            Tanggal Panen *
          </label>
          <input
            v-model="form.harvested_at"
            type="date"
            required
            class="w-full h-10 px-3 rounded border border-outline-variant bg-surface-container-lowest text-body-sm text-on-surface tnum"
          />
        </div>

        <div>
          <label class="block text-label-sm font-semibold text-on-surface mb-1">
            Total Berat (kg) *
          </label>
          <input
            v-model="form.total_weight_kg"
            type="number"
            step="0.1"
            min="0.1"
            required
            placeholder="Contoh: 45.5"
            class="w-full h-10 px-3 rounded border border-outline-variant bg-surface-container-lowest text-body-sm text-on-surface tnum"
          />
        </div>

        <div>
          <label class="block text-label-sm font-semibold text-on-surface mb-1">
            Harga Jual / kg (Rp) *
          </label>
          <input
            v-model="form.price_per_kg"
            type="number"
            min="0"
            step="500"
            required
            placeholder="Contoh: 26000"
            class="w-full h-10 px-3 rounded border border-outline-variant bg-surface-container-lowest text-body-sm text-on-surface tnum"
          />
        </div>

        <div>
          <label class="block text-label-sm font-semibold text-on-surface mb-1">
            Jumlah Ekor (Opsional)
          </label>
          <input
            v-model="form.fish_count"
            type="number"
            min="1"
            placeholder="Contoh: 180"
            class="w-full h-10 px-3 rounded border border-outline-variant bg-surface-container-lowest text-body-sm text-on-surface tnum"
          />
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
          <label class="block text-label-sm font-semibold text-on-surface mb-1">
            Pembeli / Pengepul (Opsional)
          </label>
          <input
            v-model="form.buyer_name"
            type="text"
            maxlength="120"
            placeholder="Contoh: Pak Budi / Pasar Induk"
            class="w-full h-10 px-3 rounded border border-outline-variant bg-surface-container-lowest text-body-sm text-on-surface"
          />
        </div>

        <div>
          <label class="block text-label-sm font-semibold text-on-surface mb-1">
            Catatan Tambahan (Opsional)
          </label>
          <input
            v-model="form.notes"
            type="text"
            maxlength="500"
            placeholder="Contoh: Panen sortir ukuran konsumsi"
            class="w-full h-10 px-3 rounded border border-outline-variant bg-surface-container-lowest text-body-sm text-on-surface"
          />
        </div>
      </div>

      <div class="flex justify-end gap-2 pt-2">
        <AppButton type="button" variant="secondary" size="sm" @click="showForm = false">
          Batal
        </AppButton>
        <AppButton type="submit" variant="primary" size="sm" :loading="submitting">
          <AppIcon name="save" :size="16" />
          <span>Simpan Catatan</span>
        </AppButton>
      </div>
    </form>
    <AppSkeleton v-if="loading && !logs.length" :lines="4" height-class="h-10" />

    <ErrorState
      v-else-if="error"
      title="Gagal memuat catatan panen"
      :message="error"
      @retry="fetchLogs"
    />

    <EmptyState
      v-else-if="!logs.length"
      icon="inventory_2"
      title="Belum ada catatan panen"
      description="Klik tombol 'Catat Panen' di atas untuk mencatat hasil panen dan penjualan ikan."
    />

    <div v-else class="overflow-x-auto rounded-md border border-outline-variant/25">
      <table class="w-full text-left border-collapse">
        <thead>
          <tr class="bg-surface-container-low text-label-sm text-on-surface-variant border-b border-outline-variant/30">
            <th class="py-2.5 px-3.5 font-semibold">Tanggal</th>
            <th class="py-2.5 px-3.5 font-semibold text-right">Berat</th>
            <th class="py-2.5 px-3.5 font-semibold text-right">Jumlah</th>
            <th class="py-2.5 px-3.5 font-semibold text-right">Harga/kg</th>
            <th class="py-2.5 px-3.5 font-semibold text-right">Total Omzet</th>
            <th class="py-2.5 px-3.5 font-semibold">Pembeli &amp; Catatan</th>
            <th class="py-2.5 px-3.5 font-semibold text-center">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-outline-variant/20 text-body-sm">
          <tr
            v-for="log in logs"
            :key="log.id"
            class="hover:bg-surface-container-low/50 transition-colors"
          >
            <td class="py-2.5 px-3.5 font-medium text-on-surface whitespace-nowrap tnum">
              {{ formatDateId(log.harvested_at) }}
            </td>
            <td class="py-2.5 px-3.5 text-right font-semibold text-on-surface whitespace-nowrap tnum">
              {{ formatNumber(log.total_weight_kg, 1) }} kg
            </td>
            <td class="py-2.5 px-3.5 text-right text-on-surface-variant whitespace-nowrap tnum">
              {{ log.fish_count ? `${formatNumber(log.fish_count)} ekor` : '—' }}
            </td>
            <td class="py-2.5 px-3.5 text-right text-on-surface-variant whitespace-nowrap tnum">
              {{ formatRupiah(log.price_per_kg) }}
            </td>
            <td class="py-2.5 px-3.5 text-right font-bold text-primary whitespace-nowrap tnum">
              {{ formatRupiah(log.total_revenue) }}
            </td>
            <td class="py-2.5 px-3.5 text-on-surface-variant">
              <span v-if="log.buyer_name" class="font-semibold text-on-surface block">
                {{ log.buyer_name }}
              </span>
              <span class="text-label-sm">
                {{ log.notes || (log.buyer_name ? '' : '—') }}
              </span>
            </td>
            <td class="py-2.5 px-3.5 text-center">
              <button
                type="button"
                class="p-1.5 rounded text-danger hover:bg-danger/10 transition-colors disabled:opacity-50"
                :disabled="deletingId === log.id"
                title="Hapus catatan"
                @click="handleDelete(log)"
              >
                <AppIcon name="delete" :size="18" />
              </button>
            </td>
          </tr>
        </tbody>
      </table>
    </div>
  </AppCard>
</template>

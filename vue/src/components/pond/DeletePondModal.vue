<script setup>
import { computed, ref, watch } from 'vue';
import { usePondStore } from '@/stores/pond';
import { useToast } from '@/composables/useToast';
import { extractApiError } from '@/composables/useCommandRunner';
import AppButton from '@/components/ui/AppButton.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import AppIcon from '@/components/ui/AppIcon.vue';

const props = defineProps({
  open: { type: Boolean, default: false },
  pond: { type: Object, default: null },
});

const emit = defineEmits(['close', 'deleted']);

const pondStore = usePondStore();
const toast = useToast();

const confirmName = ref('');
const deleting = ref(false);

const pondName = computed(() => props.pond?.name || '');
const dialogTitle = computed(() => (pondName.value ? `Hapus Kolam ${pondName.value}?` : 'Hapus Kolam?'));
const isMatch = computed(() => Boolean(pondName.value) && confirmName.value === pondName.value);

watch(
  () => props.open,
  (isOpen) => {
    if (isOpen) {
      confirmName.value = '';
      deleting.value = false;
    }
  },
);

function handleClose() {
  if (deleting.value) return;
  emit('close');
}

async function handleDelete() {
  if (!props.pond?.id || !isMatch.value || deleting.value) return;

  deleting.value = true;
  try {
    const deletedId = props.pond.id;
    await pondStore.deletePond(deletedId);
    toast.success('Kolam berhasil dihapus');
    emit('deleted', deletedId);
    emit('close');
  } catch (err) {
    toast.error(extractApiError(err, 'Gagal menghapus kolam. Silakan coba lagi.'));
  } finally {
    deleting.value = false;
  }
}
</script>

<template>
  <AppDialog :open="open" :title="dialogTitle" @close="handleClose">
    <div class="space-y-4">
      <div class="flex items-start gap-3 p-3.5 rounded-md bg-error-container/50 border border-danger/30">
        <AppIcon name="warning" :size="20" class="text-danger shrink-0 mt-0.5" />
        <p class="text-body-sm text-on-surface">
          Kolam, perangkat yang terhubung, dan seluruh data sensor serta riwayatnya akan dihapus permanen. Tindakan ini tidak bisa dibatalkan.
        </p>
      </div>

      <div class="space-y-1.5">
        <label for="delete-pond-confirm-input" class="block text-label-md font-semibold text-on-surface">
          Ketik <span class="font-bold text-danger">{{ pondName }}</span> untuk konfirmasi
        </label>
        <input
          id="delete-pond-confirm-input"
          v-model="confirmName"
          type="text"
          :disabled="deleting"
          :placeholder="pondName"
          autocomplete="off"
          class="w-full rounded border border-outline-variant bg-surface-container-lowest px-3 py-2 text-body-sm text-on-surface placeholder:text-on-surface-variant/50 focus:border-danger focus:outline-none focus:ring-2 focus:ring-danger/25 disabled:opacity-60"
          @keydown.enter.prevent="handleDelete"
        />
      </div>
    </div>

    <template #footer>
      <AppButton variant="secondary" :disabled="deleting" @click="handleClose">
        Batal
      </AppButton>
      <AppButton
        variant="danger"
        :disabled="!isMatch || deleting"
        :loading="deleting"
        @click="handleDelete"
      >
        <AppIcon v-if="!deleting" name="delete" :size="16" />
        <span>Hapus Permanen</span>
      </AppButton>
    </template>
  </AppDialog>
</template>

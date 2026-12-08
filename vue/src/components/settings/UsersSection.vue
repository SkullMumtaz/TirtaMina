<script setup>
import { ref } from 'vue';
import { usersApi } from '@/api/settings';
import { extractApiError } from '@/composables/useCommandRunner';
import AppButton from '@/components/ui/AppButton.vue';
import AppCard from '@/components/ui/AppCard.vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import AppSkeleton from '@/components/ui/AppSkeleton.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import ErrorState from '@/components/ui/ErrorState.vue';
import StatusChip from '@/components/ui/StatusChip.vue';

const props = defineProps({
  users: { type: Array, default: () => [] },
  ponds: { type: Array, default: () => [] },
  currentUserId: { type: Number, default: null },
  loading: { type: Boolean, default: false },
  error: { type: String, default: '' },
});

const emit = defineEmits(['retry', 'changed']);

const modalOpen = ref(false);
const editingUser = ref(null);
const formName = ref('');
const formEmail = ref('');
const formPassword = ref('');
const formRole = ref('operator');
const formPondIds = ref([]);
const saving = ref(false);
const modalError = ref('');

const deleteTarget = ref(null);
const deleting = ref(false);
const deleteError = ref('');

function openCreate() {
  editingUser.value = null;
  formName.value = '';
  formEmail.value = '';
  formPassword.value = '';
  formRole.value = 'operator';
  formPondIds.value = [];
  modalError.value = '';
  modalOpen.value = true;
}

function openEdit(user) {
  editingUser.value = user;
  formName.value = user.name || '';
  formEmail.value = user.email || '';
  formPassword.value = '';
  formRole.value = user.role || 'operator';
  formPondIds.value = Array.isArray(user.pond_ids)
    ? [...user.pond_ids]
    : (user.ponds || []).map((p) => p.id);
  modalError.value = '';
  modalOpen.value = true;
}

function togglePondId(id) {
  if (formPondIds.value.includes(id)) {
    formPondIds.value = formPondIds.value.filter((x) => x !== id);
  } else {
    formPondIds.value = [...formPondIds.value, id];
  }
}

async function submitUser() {
  if (saving.value) return;
  modalError.value = '';

  const name = formName.value.trim();
  const email = formEmail.value.trim();
  const password = formPassword.value;

  if (!name || !email) {
    modalError.value = 'Nama dan email wajib diisi.';
    return;
  }

  if (!editingUser.value && password.length < 12) {
    modalError.value = 'Kata sandi minimal 12 karakter.';
    return;
  }

  if (editingUser.value && password && password.length < 12) {
    modalError.value = 'Kata sandi baru minimal 12 karakter.';
    return;
  }

  const payload = {
    name,
    email,
    role: formRole.value,
    pond_ids: formPondIds.value,
  };
  if (password) {
    payload.password = password;
  }

  saving.value = true;
  try {
    if (editingUser.value) {
      await usersApi.update(editingUser.value.id, payload);
    } else {
      await usersApi.create(payload);
    }
    modalOpen.value = false;
    emit('changed');
  } catch (err) {
    modalError.value = extractApiError(err, 'Gagal menyimpan data pengguna.');
  } finally {
    saving.value = false;
  }
}

async function confirmDelete() {
  if (!deleteTarget.value || deleting.value) return;
  deleting.value = true;
  deleteError.value = '';
  try {
    await usersApi.remove(deleteTarget.value.id);
    deleteTarget.value = null;
    emit('changed');
  } catch (err) {
    deleteError.value = extractApiError(err, 'Gagal menghapus pengguna.');
  } finally {
    deleting.value = false;
  }
}
</script>

<template>
  <AppCard class="space-y-4">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-outline-variant/25">
      <div class="flex items-center gap-2.5">
        <div class="w-10 h-10 rounded-md bg-surface-container text-primary flex items-center justify-center shrink-0">
          <AppIcon name="person" :size="22" />
        </div>
        <div>
          <h3 class="text-headline-sm font-bold text-on-surface">Manajemen Pengguna (Admin)</h3>
          <p class="text-label-sm text-on-surface-variant">
            Kelola akun operator/admin dan penugasan akses kolam
          </p>
        </div>
      </div>

      <AppButton variant="primary" size="sm" @click="openCreate">
        <AppIcon name="add" :size="18" />
        <span>Tambah Pengguna</span>
      </AppButton>
    </div>

    <div v-if="loading && !users.length" class="py-2">
      <AppSkeleton :lines="3" height-class="h-12" />
    </div>

    <ErrorState
      v-else-if="error"
      title="Gagal memuat daftar pengguna"
      :message="error"
      @retry="emit('retry')"
    />

    <EmptyState
      v-else-if="!users.length"
      icon="person"
      title="Belum ada pengguna lain"
      description="Tambahkan akun operator atau admin melalui tombol di atas."
    />

    <div v-else class="divide-y divide-outline-variant/25">
      <div
        v-for="user in users"
        :key="user.id"
        class="py-3.5 first:pt-0 last:pb-0 flex flex-col sm:flex-row sm:items-center justify-between gap-3"
      >
        <div class="min-w-0 space-y-1">
          <div class="flex flex-wrap items-center gap-2">
            <span class="text-body-md font-bold text-on-surface">{{ user.name }}</span>
            <StatusChip
              :status="user.role === 'admin' ? 'info' : 'normal'"
              :label="user.role === 'admin' ? 'Admin' : 'Operator'"
              :dot="false"
            />
            <span
              v-if="user.id === currentUserId"
              class="px-2 py-0.5 rounded bg-surface-container-low text-label-sm font-semibold text-primary"
            >
              Anda
            </span>
          </div>
          <p class="text-label-sm text-on-surface-variant">{{ user.email }}</p>
          <p class="text-label-sm text-on-surface-variant">
            Akses kolam:
            <span class="font-medium text-on-surface">
              {{
                user.role === 'admin'
                  ? 'Semua Kolam'
                  : (user.ponds || []).length
                    ? user.ponds.map((p) => p.name).join(', ')
                    : 'Belum ditugaskan'
              }}
            </span>
          </p>
        </div>

        <div class="flex items-center gap-2 shrink-0">
          <AppButton variant="secondary" size="sm" @click="openEdit(user)">
            <AppIcon name="edit" :size="16" />
            <span>Ubah</span>
          </AppButton>

          <AppButton
            v-if="user.id !== currentUserId"
            variant="danger"
            size="sm"
            @click="deleteTarget = user; deleteError = ''"
          >
            <AppIcon name="delete" :size="16" />
            <span>Hapus</span>
          </AppButton>
        </div>
      </div>
    </div>

    <!-- Create / Edit User Modal -->
    <AppDialog
      :open="modalOpen"
      :title="editingUser ? 'Ubah Pengguna' : 'Tambah Pengguna Baru'"
      @close="modalOpen = false"
    >
      <form class="space-y-4" @submit.prevent="submitUser">
        <div>
          <label for="usr-name" class="block text-label-md font-semibold text-on-surface mb-1">
            Nama Lengkap
          </label>
          <input
            id="usr-name"
            v-model="formName"
            type="text"
            required
            class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
          />
        </div>

        <div>
          <label for="usr-email" class="block text-label-md font-semibold text-on-surface mb-1">
            Email
          </label>
          <input
            id="usr-email"
            v-model="formEmail"
            type="email"
            required
            class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
          />
        </div>

        <div>
          <label for="usr-pass" class="block text-label-md font-semibold text-on-surface mb-1">
            {{ editingUser ? 'Kata Sandi Baru (opsional, min 12 karakter)' : 'Kata Sandi (min 12 karakter)' }}
          </label>
          <input
            id="usr-pass"
            v-model="formPassword"
            type="password"
            :required="!editingUser"
            minlength="12"
            autocomplete="new-password"
            class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50"
          />
        </div>

        <div>
          <label for="usr-role" class="block text-label-md font-semibold text-on-surface mb-1">
            Peran
          </label>
          <select
            id="usr-role"
            v-model="formRole"
            :disabled="editingUser?.id === currentUserId"
            class="w-full h-10 px-3 rounded border border-secondary-fixed-dim/40 bg-surface-container-lowest text-body-sm text-on-surface focus:border-primary focus:ring-2 focus:ring-secondary-fixed-dim/50 disabled:opacity-60"
          >
            <option value="operator">Operator</option>
            <option value="admin">Admin</option>
          </select>
        </div>

        <div v-if="formRole === 'operator' && ponds.length" class="space-y-2">
          <span class="block text-label-md font-semibold text-on-surface">Penugasan Akses Kolam</span>
          <div class="space-y-1.5">
            <label
              v-for="pond in ponds"
              :key="pond.id"
              class="flex items-center gap-2.5 p-2.5 rounded-md bg-surface-container-low border border-outline-variant/25 cursor-pointer"
            >
              <input
                type="checkbox"
                :checked="formPondIds.includes(pond.id)"
                class="rounded text-primary focus:ring-primary"
                @change="togglePondId(pond.id)"
              />
              <span class="text-body-sm text-on-surface font-medium">{{ pond.name }}</span>
            </label>
          </div>
        </div>

        <p v-if="modalError" class="text-label-sm text-danger font-medium">{{ modalError }}</p>

        <div class="flex justify-end gap-2 pt-2">
          <AppButton type="button" variant="secondary" @click="modalOpen = false">Batal</AppButton>
          <AppButton type="submit" variant="primary" :loading="saving">
            <AppIcon name="save" :size="16" />
            <span>{{ editingUser ? 'Simpan Perubahan' : 'Buat Akun' }}</span>
          </AppButton>
        </div>
      </form>
    </AppDialog>

    <!-- Delete User Confirmation -->
    <AppDialog
      :open="Boolean(deleteTarget)"
      title="Hapus Pengguna"
      @close="deleteTarget = null"
    >
      <div class="space-y-2 text-body-sm text-on-surface">
        <p>
          Apakah Anda yakin ingin menghapus akun <strong>{{ deleteTarget?.name }}</strong>
          ({{ deleteTarget?.email }})?
        </p>
        <p v-if="deleteError" class="text-label-sm text-danger font-medium">{{ deleteError }}</p>
      </div>

      <template #footer>
        <AppButton variant="secondary" @click="deleteTarget = null">Batal</AppButton>
        <AppButton variant="danger" :loading="deleting" @click="confirmDelete">
          <AppIcon name="delete" :size="16" />
          <span>Hapus Akun</span>
        </AppButton>
      </template>
    </AppDialog>
  </AppCard>
</template>

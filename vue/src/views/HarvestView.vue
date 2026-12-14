<script setup>
import { computed, ref } from 'vue';
import { usePondStore } from '@/stores/pond';
import AppButton from '@/components/ui/AppButton.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import AppSkeleton from '@/components/ui/AppSkeleton.vue';
import EmptyState from '@/components/ui/EmptyState.vue';
import ErrorState from '@/components/ui/ErrorState.vue';
import HarvestSection from '@/components/pond/HarvestSection.vue';
import AddPondModal from '@/components/pond/AddPondModal.vue';

const pondStore = usePondStore();
const addPondOpen = ref(false);

const activePond = computed(() => pondStore.selectedPond);
</script>

<template>
  <div class="space-y-5 md:space-y-6">
    <ErrorState
      v-if="pondStore.error && !pondStore.ponds.length && !pondStore.loadingPonds"
      title="Gagal memuat daftar kolam"
      :message="pondStore.error"
      @retry="pondStore.fetchPonds"
    />

    <EmptyState
      v-else-if="!pondStore.loadingPonds && !pondStore.ponds.length"
      icon="inventory_2"
      title="Belum ada kolam"
      description="Tambahkan kolam terlebih dahulu untuk mulai mencatat hasil panen."
    >
      <template #action>
        <AppButton variant="primary" @click="addPondOpen = true">
          <AppIcon name="add" :size="18" />
          <span>Tambah Kolam</span>
        </AppButton>
      </template>
    </EmptyState>

    <AppSkeleton
      v-else-if="pondStore.loadingPonds && !pondStore.ponds.length"
      :lines="5"
      height-class="h-8"
    />

    <template v-else-if="activePond">
      <div>
        <h2 class="text-headline-sm md:text-headline-md font-bold text-on-surface">
          Catatan Panen · {{ activePond.name }}
        </h2>
        <p class="text-body-sm text-on-surface-variant mt-0.5">
          Kelola rekap hasil panen dan penjualan ikan untuk kolam yang dipilih.
        </p>
      </div>

      <HarvestSection
        :pond-id="activePond.id"
        :pond-name="activePond.name"
      />
    </template>

    <AddPondModal
      :open="addPondOpen"
      @close="addPondOpen = false"
    />
  </div>
</template>

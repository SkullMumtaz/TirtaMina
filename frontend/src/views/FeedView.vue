<script setup>
import { usePondControlWorkspace } from '@/composables/usePondControlWorkspace';
import PondWorkspaceShell from '@/components/control/PondWorkspaceShell.vue';
import ActuatorControlSection from '@/components/control/ActuatorControlSection.vue';
import FeedManagementSection from '@/components/feed/FeedManagementSection.vue';

const workspace = usePondControlWorkspace();
</script>

<template>
  <PondWorkspaceShell
    :workspace="workspace"
    title="Jadwal &amp; Pakan"
    subtitle="Pemberian pakan manual berdasarkan durasi, kalibrasi dispenser, dan jadwal rutin ESP32"
  >
    <div class="space-y-6">
      <FeedManagementSection :workspace="workspace" />

      <div class="hidden md:block pt-6 border-t border-outline-variant/30 space-y-4">
        <div>
          <h3 class="text-headline-sm font-bold text-on-surface">Kontrol Aktuator Kolam</h3>
          <p class="text-body-sm text-on-surface-variant">
            Pengaturan mode otomatis/manual heater, siklus filter air, dan log aktivitas aktuator
          </p>
        </div>
        <ActuatorControlSection :workspace="workspace" />
      </div>
    </div>
  </PondWorkspaceShell>
</template>

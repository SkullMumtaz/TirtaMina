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
    title="Kontrol Aktuator"
    subtitle="Kendali heater, filter air, serta jadwal &amp; kalibrasi pakan otomatis"
  >
    <div class="space-y-6">
      <ActuatorControlSection :workspace="workspace" show-mobile-feed-link />

      <div class="hidden md:block pt-6 border-t border-outline-variant/30 space-y-4">
        <div>
          <h3 class="text-headline-sm font-bold text-on-surface">Pakan &amp; Jadwal Otomatis</h3>
          <p class="text-body-sm text-on-surface-variant">
            Pemberian pakan manual, kalibrasi dispenser servo, jadwal rutin, dan riwayat pakan
          </p>
        </div>
        <FeedManagementSection :workspace="workspace" />
      </div>
    </div>
  </PondWorkspaceShell>
</template>

<script setup>
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import { controlApi } from '@/api/control';
import AppCard from '@/components/ui/AppCard.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import HeaterControlCard from './HeaterControlCard.vue';
import FilterControlCard from './FilterControlCard.vue';
import ActivityLogSection from './ActivityLogSection.vue';

const props = defineProps({
  workspace: { type: Object, required: true },
  showMobileFeedLink: { type: Boolean, default: false },
});

const pond = computed(() => props.workspace.activePond.value);
const hasDevice = computed(() => Boolean(props.workspace.device.value));
const commandPending = computed(() => props.workspace.commandRunner.isPending.value);

const heaterState = computed(() => props.workspace.actuators.value?.heater || null);
const filterState = computed(() => props.workspace.actuators.value?.filter || null);
const feederState = computed(() => props.workspace.actuators.value?.feeder || null);

async function handleActuatorCommand({ type, action }) {
  const pondId = pond.value?.id;
  if (!pondId) return;

  await props.workspace.commandRunner.runCommand(
    pondId,
    type,
    () => controlApi.sendActuatorCommand(pondId, type, action),
    {
      onTerminal: async () => {
        await props.workspace.refreshAllAfterAction();
      },
    },
  );
}
</script>

<template>
  <section v-if="pond" class="space-y-5 md:space-y-6">
    <!-- Heater + Filter Cards -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 md:gap-gutter-desktop">
      <HeaterControlCard
        :pond="pond"
        :state="heaterState"
        :reading="workspace.reading.value"
        :level-crit-min="workspace.levelCritMin.value"
        :temp-crit-max="workspace.tempCritMax.value"
        :interlock-reason="workspace.heaterInterlockReason.value"
        :command-pending="commandPending"
        :has-device="hasDevice"
        @command="handleActuatorCommand"
        @updated="workspace.refreshAllAfterAction"
      />

      <FilterControlCard
        :pond="pond"
        :state="filterState"
        :reading="workspace.reading.value"
        :level-crit-min="workspace.levelCritMin.value"
        :interlock-reason="workspace.filterInterlockReason.value"
        :command-pending="commandPending"
        :has-device="hasDevice"
        @command="handleActuatorCommand"
        @updated="workspace.refreshAllAfterAction"
      />
    </div>

    <!-- Mobile quick shortcut to /pakan (hidden on desktop where both sections appear together) -->
    <AppCard v-if="showMobileFeedLink" class="md:hidden">
      <div class="flex items-center justify-between gap-3">
        <div class="flex items-center gap-3 min-w-0">
          <div class="w-10 h-10 rounded-md bg-secondary-container text-primary flex items-center justify-center shrink-0">
            <AppIcon name="restaurant" :size="20" />
          </div>
          <div class="min-w-0">
            <h3 class="text-label-lg font-bold text-on-surface">Feeder &amp; Jadwal Pakan</h3>
            <p class="text-label-sm text-on-surface-variant truncate">
              Status: {{ feederState?.is_on ? 'Aktif' : 'Siaga' }} · Kelola pakan manual, jadwal &amp; kalibrasi
            </p>
          </div>
        </div>

        <RouterLink
          to="/pakan"
          class="inline-flex items-center gap-1 min-h-[44px] px-3.5 py-2 rounded bg-primary-container text-on-primary text-label-md font-semibold hover:bg-primary transition-colors shrink-0"
        >
          <span>Buka</span>
          <AppIcon name="chevron_right" :size="16" />
        </RouterLink>
      </div>
    </AppCard>

    <!-- Activity Log -->
    <ActivityLogSection
      :logs="workspace.activityLogs.value"
      :meta="workspace.activityMeta.value"
      :filters="workspace.activityFilters.value"
      :loading="workspace.activityLoading.value"
      :error="workspace.activityError.value"
      @filter-change="workspace.setActivityFilters"
      @retry="workspace.fetchActivity()"
    />
  </section>
</template>

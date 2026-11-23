<script setup>
import { computed } from 'vue';
import { controlApi } from '@/api/control';
import ManualFeedCard from './ManualFeedCard.vue';
import FeederCalibrationCard from './FeederCalibrationCard.vue';
import FeedScheduleSection from './FeedScheduleSection.vue';
import FeedLogSection from './FeedLogSection.vue';

const props = defineProps({
  workspace: { type: Object, required: true },
});

const pond = computed(() => props.workspace.activePond.value);
const hasDevice = computed(() => Boolean(props.workspace.device.value));
const commandPending = computed(() => props.workspace.commandRunner.isPending.value);
const feederState = computed(() => props.workspace.actuators.value?.feeder || null);

const wibDateKeyFormatter = new Intl.DateTimeFormat('en-CA', {
  timeZone: 'Asia/Jakarta',
  year: 'numeric',
  month: '2-digit',
  day: '2-digit',
});

function toWibDateKey(input) {
  if (!input) return '';
  const date = new Date(input);
  if (Number.isNaN(date.getTime())) return '';
  return wibDateKeyFormatter.format(date);
}

const todayWibKey = computed(() => wibDateKeyFormatter.format(new Date()));

const fedTodayCount = computed(() => {
  return props.workspace.recentOkFeeds.value.filter(
    (log) => log.result === 'ok' && toWibDateKey(log.fed_at) === todayWibKey.value,
  ).length;
});

const lastOkFeedAt = computed(() => {
  const okLogs = props.workspace.recentOkFeeds.value.filter((log) => log.result === 'ok');
  return okLogs.length ? okLogs[0].fed_at : null;
});

async function handleManualFeed(durationSeconds) {
  const pondId = pond.value?.id;
  if (!pondId) return;

  await props.workspace.commandRunner.runCommand(
    pondId,
    'feed',
    () => controlApi.sendFeed(pondId, durationSeconds),
    {
      onTerminal: async () => {
        await props.workspace.refreshAllAfterAction();
      },
    },
  );
}

function handleCalibrated(updatedPond) {
  if (updatedPond) {
    props.workspace.pondStore.updatePondData(updatedPond);
  }
  props.workspace.refreshAllAfterAction();
}
</script>

<template>
  <section v-if="pond" class="space-y-5 md:space-y-6">
    <!-- Top Row: Manual Feed + Calibration -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 md:gap-gutter-desktop items-start">
      <div class="lg:col-span-7">
        <ManualFeedCard
          :pond="pond"
          :feeder-state="feederState"
          :fed-today-count="fedTodayCount"
          :last-ok-feed-at="lastOkFeedAt"
          :command-pending="commandPending"
          :has-device="hasDevice"
          @feed="handleManualFeed"
        />
      </div>

      <div class="lg:col-span-5">
        <FeederCalibrationCard
          :pond="pond"
          :command-pending="commandPending"
          :has-device="hasDevice"
          @test-feed="handleManualFeed"
          @calibrated="handleCalibrated"
        />
      </div>
    </div>

    <!-- Schedule CRUD + Feed Logs -->
    <div class="grid grid-cols-1 xl:grid-cols-12 gap-4 md:gap-gutter-desktop items-start">
      <div class="xl:col-span-7">
        <FeedScheduleSection
          :pond="pond"
          :schedules="workspace.schedules.value"
          :loading="workspace.schedulesLoading.value"
          :error="workspace.schedulesError.value"
          @changed="workspace.fetchSchedules()"
          @retry="workspace.fetchSchedules()"
        />
      </div>

      <div class="xl:col-span-5">
        <FeedLogSection
          :logs="workspace.feedLogs.value"
          :meta="workspace.feedLogsMeta.value"
          :filters="workspace.feedLogsFilters.value"
          :loading="workspace.feedLogsLoading.value"
          :error="workspace.feedLogsError.value"
          @filter-change="workspace.setFeedLogsFilters"
          @retry="workspace.fetchFeedLogs()"
        />
      </div>
    </div>
  </section>
</template>

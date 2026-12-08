import { computed, ref } from 'vue';
import { controlApi } from '@/api/control';

const POLL_INTERVAL_MS = 1500;
const MAX_POLL_ATTEMPTS = 40; // ~60s safety cap if queue/scheduler is down

const activeCommand = ref(null);
const activePondId = ref(null);
const isSubmitting = ref(false);
const rejectionError = ref('');
const rejectionContext = ref(null); // 'heater' | 'filter' | 'feed' | null

let pollTimer = null;
let pollAbort = null;
let runSeq = 0;

export function extractApiError(err, fallback = 'Perintah gagal diproses.') {
  const errors = err?.errors;
  if (errors && typeof errors === 'object') {
    const priorityKeys = [
      'interlock',
      'feed',
      'duration_s',
      'device',
      'action',
      'heater_off_above_c',
      'heater_on_below_c',
    ];
    for (const key of priorityKeys) {
      if (Array.isArray(errors[key]) && errors[key].length) {
        return errors[key][0];
      }
    }
    for (const msgs of Object.values(errors)) {
      if (Array.isArray(msgs) && msgs.length) {
        return msgs[0];
      }
    }
  }
  return err?.message || fallback;
}

export function isTerminalStatus(status) {
  return ['acked', 'failed', 'timeout'].includes(status);
}

function stopPolling() {
  if (pollTimer !== null) {
    clearTimeout(pollTimer);
    pollTimer = null;
  }
  if (pollAbort) {
    pollAbort.abort();
    pollAbort = null;
  }
}

export function useCommandRunner() {
  const isPending = computed(() => {
    if (isSubmitting.value) return true;
    const status = activeCommand.value?.status;
    return status === 'pending' || status === 'sent';
  });

  function clearForPond(pondId = null) {
    if (pondId && activePondId.value === pondId) {
      return;
    }
    runSeq += 1;
    stopPolling();
    isSubmitting.value = false;
    activeCommand.value = null;
    activePondId.value = pondId;
    rejectionError.value = '';
    rejectionContext.value = null;
  }

  function dismissStatus() {
    if (isPending.value) return;
    runSeq += 1;
    stopPolling();
    activeCommand.value = null;
    rejectionError.value = '';
    rejectionContext.value = null;
  }

  async function pollUntilTerminal(commandId, pondId, seq, onTerminal) {
    let attempts = 0;

    const step = async () => {
      if (seq !== runSeq || activePondId.value !== pondId) return;

      attempts += 1;
      pollAbort = new AbortController();

      try {
        const res = await controlApi.getCommand(commandId, { signal: pollAbort.signal });
        if (seq !== runSeq || activePondId.value !== pondId) return;

        const cmd = res?.data;
        if (!cmd) return;

        activeCommand.value = cmd;

        if (isTerminalStatus(cmd.status)) {
          stopPolling();
          if (cmd.status === 'failed' || cmd.status === 'timeout') {
            rejectionError.value =
              cmd.reason ||
              (cmd.status === 'timeout'
                ? 'Timeout menunggu konfirmasi perangkat ESP32.'
                : 'Perintah gagal dieksekusi oleh perangkat.');
            rejectionContext.value = cmd.type || null;
          }
          if (typeof onTerminal === 'function') {
            await onTerminal(cmd);
          }
          return;
        }

        if (attempts >= MAX_POLL_ATTEMPTS) {
          stopPolling();
          activeCommand.value = {
            ...cmd,
            status: 'timeout',
            reason: 'Waktu tunggu konfirmasi perangkat habis.',
          };
          rejectionError.value = 'Waktu tunggu konfirmasi perangkat habis.';
          rejectionContext.value = cmd.type || null;
          if (typeof onTerminal === 'function') {
            await onTerminal(activeCommand.value);
          }
          return;
        }
      } catch (err) {
        if (err?.name === 'AbortError' || seq !== runSeq) return;
        if (attempts >= MAX_POLL_ATTEMPTS) {
          stopPolling();
          rejectionError.value = extractApiError(err, 'Gagal memeriksa status perintah.');
          return;
        }
      }

      if (seq === runSeq && activePondId.value === pondId) {
        pollTimer = setTimeout(step, POLL_INTERVAL_MS);
      }
    };

    pollTimer = setTimeout(step, POLL_INTERVAL_MS);
  }

  async function runCommand(pondId, contextType, apiCall, { onTerminal } = {}) {
    if (!pondId) return { ok: false, error: 'Kolam belum dipilih.' };

    const seq = ++runSeq;
    stopPolling();

    activePondId.value = pondId;
    activeCommand.value = null;
    rejectionError.value = '';
    rejectionContext.value = null;
    isSubmitting.value = true;

    try {
      const res = await apiCall();
      if (seq !== runSeq) return { ok: false };

      const cmd = res?.data;
      if (!cmd) {
        isSubmitting.value = false;
        return { ok: true };
      }

      activeCommand.value = cmd;
      isSubmitting.value = false;

      if (isTerminalStatus(cmd.status)) {
        if (cmd.status === 'failed' || cmd.status === 'timeout') {
          rejectionError.value =
            cmd.reason || 'Perintah ditolak atau gagal dieksekusi perangkat.';
          rejectionContext.value = contextType;
        }
        if (typeof onTerminal === 'function') {
          await onTerminal(cmd);
        }
        return { ok: cmd.status === 'acked', command: cmd };
      }

      pollUntilTerminal(cmd.id, pondId, seq, onTerminal);
      return { ok: true, command: cmd };
    } catch (err) {
      if (seq !== runSeq) return { ok: false };
      isSubmitting.value = false;
      const msg = extractApiError(err, 'Perintah ditolak oleh server.');
      rejectionError.value = msg;
      rejectionContext.value = contextType;
      return { ok: false, error: msg };
    }
  }

  return {
    activeCommand,
    activePondId,
    isSubmitting,
    isPending,
    rejectionError,
    rejectionContext,
    clearForPond,
    dismissStatus,
    runCommand,
  };
}

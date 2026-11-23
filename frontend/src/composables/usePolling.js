import { onMounted, onUnmounted, ref } from 'vue';

/**
 * Poll an async fetcher at a fixed interval, pausing when the browser tab is hidden
 * and applying exponential backoff on consecutive failures.
 */
export function usePolling(fetcher, options = {}) {
  const { intervalMs = 10000, maxBackoffMs = 60000, autoStart = false } = options;

  const isRunning = ref(false);
  const isFetching = ref(false);
  const isPaused = ref(typeof document !== 'undefined' ? document.hidden : false);
  const error = ref(null);
  const consecutiveErrors = ref(0);
  const lastSuccessAt = ref(null);

  let timerId = null;
  let active = false;
  let controller = null;
  let runSeq = 0;

  function clearTimer() {
    if (timerId !== null) {
      clearTimeout(timerId);
      timerId = null;
    }
  }

  function abortInFlight() {
    if (controller) {
      controller.abort();
      controller = null;
    }
  }

  function nextDelayMs() {
    if (consecutiveErrors.value <= 0) {
      return intervalMs;
    }
    return Math.min(intervalMs * 2 ** (consecutiveErrors.value - 1), maxBackoffMs);
  }

  function scheduleNext() {
    clearTimer();
    if (!active || isPaused.value) {
      return;
    }
    timerId = setTimeout(() => {
      execute();
    }, nextDelayMs());
  }

  async function execute() {
    if (!active || isPaused.value) {
      return;
    }

    clearTimer();
    abortInFlight();

    const seq = ++runSeq;
    controller = new AbortController();
    isFetching.value = true;

    try {
      await fetcher(controller.signal);
      if (seq !== runSeq) return;
      consecutiveErrors.value = 0;
      error.value = null;
      lastSuccessAt.value = new Date();
    } catch (err) {
      if (seq !== runSeq || err?.name === 'AbortError') {
        return;
      }
      consecutiveErrors.value += 1;
      error.value = err;
    } finally {
      if (seq === runSeq) {
        isFetching.value = false;
        controller = null;
        if (active && !isPaused.value) {
          scheduleNext();
        }
      }
    }
  }

  function start(runImmediately = true) {
    active = true;
    isRunning.value = true;
    isPaused.value = typeof document !== 'undefined' ? document.hidden : false;
    if (isPaused.value) {
      return;
    }
    if (runImmediately) {
      execute();
    } else {
      scheduleNext();
    }
  }

  function stop() {
    active = false;
    isRunning.value = false;
    clearTimer();
    abortInFlight();
  }

  function refresh() {
    if (!active) {
      start(true);
      return Promise.resolve();
    }
    return execute();
  }

  function handleVisibilityChange() {
    if (typeof document === 'undefined') return;
    isPaused.value = document.hidden;
    if (document.hidden) {
      clearTimer();
      abortInFlight();
    } else if (active) {
      execute();
    }
  }

  onMounted(() => {
    if (typeof document !== 'undefined') {
      document.addEventListener('visibilitychange', handleVisibilityChange);
    }
    if (autoStart) {
      start(true);
    }
  });

  onUnmounted(() => {
    stop();
    if (typeof document !== 'undefined') {
      document.removeEventListener('visibilitychange', handleVisibilityChange);
    }
  });

  return {
    isRunning,
    isFetching,
    isPaused,
    error,
    consecutiveErrors,
    lastSuccessAt,
    start,
    stop,
    refresh,
  };
}

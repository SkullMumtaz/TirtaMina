import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent } from 'vue';
import { mount } from '@vue/test-utils';
import { usePolling } from '../usePolling';

function mountPolling(fetcher, options = {}) {
  let api;
  const Wrapper = defineComponent({
    setup() {
      api = usePolling(fetcher, options);
      return {};
    },
    template: '<div />',
  });
  const wrapper = mount(Wrapper);
  return { wrapper, api };
}

async function flushMicrotasks() {
  await vi.advanceTimersByTimeAsync(0);
}

describe('usePolling', () => {
  beforeEach(() => {
    vi.useFakeTimers();
    Object.defineProperty(document, 'hidden', { configurable: true, value: false });
  });

  afterEach(() => {
    vi.useRealTimers();
  });

  it('polls immediately when started and schedules next poll at intervalMs', async () => {
    const fetcher = vi.fn().mockResolvedValue('ok');
    const { wrapper, api } = mountPolling(fetcher, { intervalMs: 10000 });

    api.start(true);
    await flushMicrotasks();
    expect(fetcher).toHaveBeenCalledTimes(1);

    await vi.advanceTimersByTimeAsync(10000);
    expect(fetcher).toHaveBeenCalledTimes(2);

    wrapper.unmount();
    await vi.advanceTimersByTimeAsync(20000);
    expect(fetcher).toHaveBeenCalledTimes(2);
  });

  it('applies exponential backoff on consecutive errors and resets on success', async () => {
    const fetcher = vi
      .fn()
      .mockRejectedValueOnce(new Error('fail 1'))
      .mockRejectedValueOnce(new Error('fail 2'))
      .mockResolvedValueOnce('recovered');

    const { wrapper, api } = mountPolling(fetcher, {
      intervalMs: 1000,
      maxBackoffMs: 4000,
    });

    api.start(true);
    await flushMicrotasks();
    expect(fetcher).toHaveBeenCalledTimes(1);
    expect(api.consecutiveErrors.value).toBe(1);

    // Next delay = 1000 * 2^(1-1) = 1000ms
    await vi.advanceTimersByTimeAsync(1000);
    expect(fetcher).toHaveBeenCalledTimes(2);
    expect(api.consecutiveErrors.value).toBe(2);

    // Next delay = 1000 * 2^(2-1) = 2000ms
    await vi.advanceTimersByTimeAsync(1999);
    expect(fetcher).toHaveBeenCalledTimes(2);
    await vi.advanceTimersByTimeAsync(1);
    expect(fetcher).toHaveBeenCalledTimes(3);
    expect(api.consecutiveErrors.value).toBe(0);

    wrapper.unmount();
  });

  it('pauses when tab becomes hidden and resumes immediately when visible', async () => {
    const fetcher = vi.fn().mockResolvedValue('ok');
    const { wrapper, api } = mountPolling(fetcher, { intervalMs: 5000 });

    api.start(true);
    await flushMicrotasks();
    expect(fetcher).toHaveBeenCalledTimes(1);

    Object.defineProperty(document, 'hidden', { configurable: true, value: true });
    document.dispatchEvent(new Event('visibilitychange'));
    expect(api.isPaused.value).toBe(true);

    await vi.advanceTimersByTimeAsync(15000);
    expect(fetcher).toHaveBeenCalledTimes(1);

    Object.defineProperty(document, 'hidden', { configurable: true, value: false });
    document.dispatchEvent(new Event('visibilitychange'));
    await flushMicrotasks();
    expect(api.isPaused.value).toBe(false);
    expect(fetcher).toHaveBeenCalledTimes(2);

    wrapper.unmount();
  });
});

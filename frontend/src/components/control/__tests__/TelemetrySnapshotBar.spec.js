import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import TelemetrySnapshotBar from '../TelemetrySnapshotBar.vue';

describe('TelemetrySnapshotBar', () => {
  it('stacks telemetry cards into a single column on narrow mobile screens and uses min-w-0 cards', () => {
    const wrapper = mount(TelemetrySnapshotBar, {
      props: {
        reading: {
          water_temp_c: 28.4,
          ph: 7.25,
          water_level_cm: 78.5,
        },
        statuses: {
          water_temp_c: 'normal',
          ph: 'normal',
          water_level_cm: 'normal',
        },
        offline: false,
      },
    });

    const rootClasses = wrapper.classes();
    expect(rootClasses).toContain('grid-cols-1');
    expect(rootClasses).toContain('sm:grid-cols-3');
    expect(rootClasses).not.toContain('grid-cols-3');

    const cards = wrapper.findAll('.bg-surface-container-lowest.min-w-0');
    expect(cards).toHaveLength(3);
    expect(wrapper.text()).toContain('Suhu Air');
    expect(wrapper.text()).toContain('pH Air');
    expect(wrapper.text()).toContain('Tinggi Air');
  });
});

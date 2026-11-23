import { describe, expect, it } from 'vitest';
import { mount } from '@vue/test-utils';
import StatusChip from '../StatusChip.vue';

describe('StatusChip', () => {
  const cases = [
    { status: 'normal', expectedText: 'Normal', expectedClass: 'bg-secondary-container' },
    { status: 'online', expectedText: 'Online', expectedClass: 'bg-secondary-container' },
    { status: 'warning', expectedText: 'Waspada', expectedClass: 'bg-warning/15' },
    { status: 'danger', expectedText: 'Bahaya', expectedClass: 'bg-danger/15' },
    { status: 'offline', expectedText: 'Offline', expectedClass: 'bg-danger/15' },
    { status: 'info', expectedText: 'Info', expectedClass: 'bg-surface-container' },
    { status: 'unknown', expectedText: 'Tidak Diketahui', expectedClass: 'bg-surface-container' },
  ];

  it.each(cases)(
    'maps status "$status" to Indonesian label "$expectedText" and semantic styling',
    ({ status, expectedText, expectedClass }) => {
      const wrapper = mount(StatusChip, { props: { status } });
      expect(wrapper.text()).toBe(expectedText);
      expect(wrapper.classes()).toContain(expectedClass);
      expect(wrapper.find('span.w-1\\.5').exists()).toBe(true);
    },
  );

  it('supports custom label override and hiding dot', () => {
    const wrapper = mount(StatusChip, {
      props: { status: 'normal', label: 'Berhasil', dot: false },
    });

    expect(wrapper.text()).toBe('Berhasil');
    expect(wrapper.find('span.w-1\\.5').exists()).toBe(false);
  });
});

import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createI18n } from 'vue-i18n';
import TicketBookingPanel from '../components/stores/TicketBookingPanel.vue';
import en from '../locales/en.json';

const api = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn() }));
vi.mock('../services/api', () => ({ default: api }));
enableAutoUnmount(afterEach);
const adult = { groupName: 'Weekend', role: 'adult', maxAge: null, freeChildren: 1, perAdult: false, includeLodging: false,
  startNight: null, endNightExclusive: null, poolName: null, poolKind: null, basePrice: 85, lodgingPrice: 0, available: 20 };
const child = { ...adult, role: 'child', maxAge: 12, basePrice: 60 };
const types = [{ id: 'a', name: 'Standard' }, { id: 'c', name: 'Junior' }];
const envelope = (data: unknown) => ({ data: { data } });
function respond(summary = child) {
  api.get.mockResolvedValueOnce(envelope({ currency: 'EUR', enabled: true, typeSummaries: { a: adult, c: summary } }))
    .mockResolvedValueOnce(envelope(types));
}
function mountPanel() {
  return mount(TicketBookingPanel, { props: { storeId: 'local', eventId: 'event' },
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })] } });
}
function sample(total: number) {
  return envelope({ currency: 'EUR', totalText: String(total), lines: [
    { ticketTypeId: 'a', quantity: 1, discount: 0, total: 85, freeQuantity: 0, discountedQuantity: 0 },
    { ticketTypeId: 'c', quantity: 2, discount: 60, total: total - 85, freeQuantity: 1, discountedQuantity: 1 },
  ] });
}
beforeEach(() => { vi.resetAllMocks(); });
describe('Ticket booking panel', () => {
  it('uses the saved offer names, requests a quote, and displays the provider discount and total', async () => {
    respond(); api.post.mockResolvedValueOnce(sample(145));
    const wrapper = mountPanel(); await flushPromises();
    expect(wrapper.text()).toContain('Age 12 or younger'); expect(wrapper.text()).not.toContain('assign an active child');
    const inputs = wrapper.findAll('input');
    await inputs[0].setValue(1); await inputs[1].setValue(2); await wrapper.get('form').trigger('submit'); await flushPromises();
    expect(api.post).toHaveBeenCalledWith('/stores/local/tickets/events/event/booking-quote', {
      tickets: [{ ticketTypeId: 'a', quantity: 1 }, { ticketTypeId: 'c', quantity: 2 }],
    }, expect.anything());
    const result = wrapper.get('[aria-live="polite"]');
    expect(result.text()).toContain('145 EUR'); expect(result.text()).toContain('Fully discounted: 1');
    await inputs[1].setValue(1); expect(wrapper.find('[aria-live="polite"]').exists()).toBe(false);
  });

  it('flags an ordinary child without guessing its assignment, and discards a pending quote after a quantity edit', async () => {
    respond({ ...child, role: 'standard', groupName: null, freeChildren: 0 } as unknown as typeof child);
    let resolve!: (value: unknown) => void; api.post.mockReturnValueOnce(new Promise(done => { resolve = done; }));
    const wrapper = mountPanel(); await flushPromises();
    expect(wrapper.text()).toContain('assign an active child'); expect(wrapper.text()).toContain('Outside family offers');
    await wrapper.findAll('input')[0].setValue(1); await wrapper.get('form').trigger('submit');
    await wrapper.findAll('input')[0].setValue(2); resolve(sample(145)); await flushPromises();
    expect(wrapper.find('[aria-live="polite"]').exists()).toBe(false);
  });

  it('keeps the setup guide on older providers and recovers after refresh', async () => {
    api.get.mockRejectedValueOnce({ response: { data: { code: 'booking_unsupported' } } });
    const wrapper = mountPanel(); await flushPromises(); expect(wrapper.text()).toContain('2.3.1');
    expect(wrapper.text()).toContain('Meetup/Concert'); expect(api.post).not.toHaveBeenCalled();
    api.get.mockResolvedValueOnce(envelope({ enabled: false, currency: 'EUR', typeSummaries: {} }));
    await wrapper.get('button').trigger('click'); await flushPromises();
    expect(wrapper.text()).toContain('Ordinary ticket prices apply'); expect(wrapper.find('input').exists()).toBe(false);
  });

  it('ignores a prior event response when the context switches', async () => {
    let resolve!: (value: unknown) => void;
    api.get.mockReturnValueOnce(new Promise(done => { resolve = done; }));
    const wrapper = mountPanel();
    api.get.mockResolvedValueOnce(envelope({ enabled: false, currency: 'EUR', typeSummaries: {} }));
    await wrapper.setProps({ eventId: 'new' }); await flushPromises();
    resolve(envelope({ enabled: true, currency: 'EUR', typeSummaries: { a: adult } })); await flushPromises();
    expect(wrapper.text()).toContain('Ordinary ticket prices apply'); expect(api.get).toHaveBeenCalledTimes(2);
  });
});

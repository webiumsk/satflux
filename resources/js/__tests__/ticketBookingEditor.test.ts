import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createI18n } from 'vue-i18n';
import TicketBookingEditor from '../components/stores/TicketBookingEditor.vue';
import type { BookingEditor } from '../components/stores/ticketBookingEditor';
import en from '../locales/en.json';

const api = vi.hoisted(() => ({ get: vi.fn(), post: vi.fn(), put: vi.fn() }));
vi.mock('../services/api', () => ({ default: api }));
enableAutoUnmount(afterEach);
const revision = '0'.repeat(64);
const path = '/stores/local/tickets/events/event/booking-editor';
const envelope = (data: unknown) => ({ data: { data } });
function editor(): BookingEditor {
  const ordinary = { groupId: null, role: 'standard' as const, poolId: null, lodgingPrice: '0', maxAge: null };
  return {
    version: 1, revision, enabled: true, currency: 'EUR',
    ticketTypes: [{ id: 'a', name: 'Adult ticket', price: 85, active: true }, { id: 'c', name: 'Junior ticket', price: 60, active: true }],
    groups: [{ id: 'family', name: 'Weekend', freeChildren: 1, arrival: null, departure: null, perAdult: false, includeLodging: false }],
    pools: [], offers: [{ ...ordinary, ticketTypeId: 'a', groupId: 'family', role: 'adult' }, { ...ordinary, ticketTypeId: 'c' }],
  };
}
function mountEditor() {
  return mount(TicketBookingEditor, { props: { storeId: 'local', eventId: 'event' },
    global: { plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })] } });
}
type Wrapper = ReturnType<typeof mountEditor>;
const button = (w: Wrapper, label: string) => w.findAll('button').find(b => b.text() === label)!;
const field = (w: Wrapper, text: string, last = false) => {
  const labels = w.findAll('label').filter(l => l.text().startsWith(text));
  return (last ? labels[labels.length - 1] : labels[0]).find('input, select');
};
async function setup() {
  api.get.mockResolvedValueOnce(envelope(editor()));
  const w = mountEditor();
  await flushPromises();
  return w;
}
beforeEach(() => vi.resetAllMocks());

describe('editable family offers', () => {
  it('opens the offer form when enabling a new event and blocks incomplete offers', async () => {
    const initial = editor();
    initial.enabled = false;
    initial.groups = [];
    initial.offers = initial.offers.map(offer => ({ ...offer, groupId: null, role: 'standard' }));
    api.get.mockResolvedValueOnce(envelope(initial));
    const w = mountEditor(); await flushPromises();
    await field(w, 'Enable family offers').setValue(true);
    expect(field(w, 'Offer name').element).toHaveProperty('value', '');
    await button(w, 'Save booking rules').trigger('click');
    expect(api.put).not.toHaveBeenCalled();
    await field(w, 'Offer name').setValue('Weekend');
    await button(w, 'Save booking rules').trigger('click');
    expect(w.get('[role="alert"]').text()).toContain('assigned ticket');
    await button(w, 'Remove offer').trigger('click');
    expect(w.findAll('label').some(l => l.text() === 'Offer name')).toBe(false);
  });

  it('ignores a preview response after an edit or navigating to another event', async () => {
    const w = await setup();
    let resolve!: (value: unknown) => void;
    api.post.mockReturnValueOnce(new Promise(done => { resolve = done; }));
    await w.get('input[aria-label]').setValue(1);
    await w.findAll('form')[1].trigger('submit');
    await field(w, 'Offer name').setValue('New name');
    api.get.mockResolvedValueOnce(envelope(editor()));
    await w.setProps({ eventId: 'other' }); await flushPromises();
    resolve(envelope({ currency: 'EUR', totalText: '85', lines: [] }));
    await flushPromises();
    expect(w.find('[aria-live="polite"]').exists()).toBe(false);
    expect(field(w, 'Offer name').element).toHaveProperty('value', 'Weekend');
  });

  it('lets the organizer fix the child assignment and preview the unsaved rules before saving them', async () => {
    const w = await setup();
    expect(w.text()).toContain('Assign an active child ticket');
    await field(w, 'Family offer', true).setValue('family');
    await field(w, 'Who is this ticket for?', true).setValue('child');
    await field(w, 'Maximum child age').setValue(12);
    expect(w.text()).not.toContain('Assign an active child ticket');
    const quantities = w.findAll('input[aria-label]');
    for (const [adults, children, total] of [[1, 2, 145], [2, 1, 170]]) {
      await quantities[0].setValue(adults);
      await quantities[1].setValue(children);
      api.post.mockResolvedValueOnce(envelope({ currency: 'EUR', totalText: String(total), lines: [
        { ticketTypeId: 'c', quantity: children, total: (children - 1) * 60, discount: 60, discountedQuantity: 1, freeQuantity: 1 },
      ] }));
      await w.findAll('form')[1].trigger('submit');
      await flushPromises();
      expect(api.post).toHaveBeenLastCalledWith(path + '/preview', expect.objectContaining({ revision, offers: [
        expect.objectContaining({ ticketTypeId: 'a', groupId: 'family' }),
        expect.objectContaining({ ticketTypeId: 'c', groupId: 'family', role: 'child', maxAge: 12 }),
      ], tickets: [{ ticketTypeId: 'a', quantity: adults }, { ticketTypeId: 'c', quantity: children }] }), expect.anything());
      expect(w.get('[aria-live="polite"]').text()).toContain(total + ' EUR');
    }
    expect(api.put).not.toHaveBeenCalled();
    const response = editor();
    response.revision = '1'.repeat(64);
    Object.assign(response.offers[1], { groupId: 'family', role: 'child', maxAge: 12 });
    api.put.mockResolvedValueOnce(envelope(response));
    await button(w, 'Save booking rules').trigger('click'); await flushPromises();
    expect(Object.keys(api.put.mock.calls[0][1]).sort()).toEqual(['enabled', 'groups', 'offers', 'pools', 'revision']);
    expect(w.text()).toContain('Booking rules saved.');
    expect(button(w, 'Save booking rules').attributes('disabled')).toBeDefined();
    expect(w.emitted('state')?.at(-1)).toEqual([false, false]);
  });

  it('includes room capacity, per-adult allowances, dates and supplements in the draft quote', async () => {
    const w = await setup();
    await button(w, 'Add accommodation option').trigger('click');
    await field(w, 'Accommodation name').setValue('Private');
    await field(w, 'What can visitors book?').setValue('room');
    await field(w, 'Room code').setValue('203');
    await field(w, 'Beds in this room').setValue(2);
    await field(w, 'Arrival').setValue('2026-12-05'); await field(w, 'Departure').setValue('2026-12-06');
    await field(w, 'Apply free tickets').setValue(true);
    await field(w, 'Include accommodation').setValue(true);
    const poolSelect = field(w, 'Accommodation option');
    await poolSelect.setValue(poolSelect.findAll('option')[1].element.value);
    await field(w, 'Accommodation supplement').setValue('30,25');
    await w.get('input[aria-label]').setValue(3);
    api.post.mockRejectedValueOnce({ response: { data: { code: 'booking_unavailable' } } });
    await w.findAll('form')[1].trigger('submit'); await flushPromises();
    expect(api.post.mock.calls[0][1]).toMatchObject({
      groups: [expect.objectContaining({ arrival: '2026-12-05', departure: '2026-12-06', perAdult: true, includeLodging: true })],
      pools: [expect.objectContaining({ name: 'Private', kind: 'room', units: [{ id: '203', capacity: 2 }] })],
      offers: [expect.objectContaining({ lodgingPrice: '30.25' }), expect.objectContaining({ poolId: null })],
    });
    expect(w.get('[role="alert"]').text()).toContain('cannot be accommodated');
    await button(w, 'Remove accommodation option').trigger('click');
    expect(w.findAll('label').some(l => l.text().startsWith('Accommodation supplement'))).toBe(false);
  });

  it('preserves a high-precision accommodation price when editing an unrelated field', async () => {
    const saved = editor();
    saved.groups[0].arrival = '2026-12-05';
    saved.groups[0].departure = '2026-12-06';
    saved.pools = [{ id: 'beds', name: 'Beds', kind: 'beds', units: [{ id: '203', capacity: 2 }] }];
    Object.assign(saved.offers[0], { poolId: 'beds', lodgingPrice: '999999999.00000001' });
    api.get.mockResolvedValueOnce(envelope(saved));
    const w = mountEditor(); await flushPromises();
    await field(w, 'Offer name').setValue('Renamed');
    const supplement = field(w, 'Accommodation supplement');
    expect(supplement.element).toHaveProperty('value', '999999999.00000001');
    api.put.mockResolvedValueOnce(envelope(saved));
    await button(w, 'Save booking rules').trigger('click'); await flushPromises();
    expect(api.put.mock.calls[0][1].offers[0].lodgingPrice).toBe('999999999.00000001');
  });

  it('preserves edits on conflict and only replaces them on explicit reload', async () => {
    const w = await setup();
    await field(w, 'Offer name').setValue('Draft');
    api.put.mockRejectedValueOnce({ response: { data: { code: 'booking_conflict' } } });
    await button(w, 'Save booking rules').trigger('click'); await flushPromises();
    expect(w.get('[role="alert"]').text()).toContain('Your edits are still here');
    expect(field(w, 'Offer name').element).toHaveProperty('value', 'Draft');
    expect(button(w, 'Save booking rules').attributes('disabled')).toBeDefined();
    const remote = editor(); remote.groups[0].name = 'Remote';
    api.get.mockResolvedValueOnce(envelope(remote));
    const confirm = vi.spyOn(window, 'confirm').mockReturnValueOnce(false).mockReturnValueOnce(true);
    try {
      await button(w, 'Discard edits and reload').trigger('click');
      expect(field(w, 'Offer name').element).toHaveProperty('value', 'Draft');
      await button(w, 'Discard edits and reload').trigger('click'); await flushPromises();
      expect(field(w, 'Offer name').element).toHaveProperty('value', 'Remote');
    } finally { confirm.mockRestore(); }
  });

  it('asks before removing an enabled policy and sends a valid disabled request even after incomplete edits', async () => {
    const w = await setup();
    await field(w, 'Offer name').setValue('');
    await field(w, 'Enable family offers').setValue(false);
    const confirm = vi.spyOn(window, 'confirm').mockReturnValueOnce(false).mockReturnValueOnce(true);
    try {
      await button(w, 'Save booking rules').trigger('click'); expect(api.put).not.toHaveBeenCalled();
      api.put.mockResolvedValueOnce(envelope({ ...editor(), enabled: false, groups: [] }));
      await button(w, 'Save booking rules').trigger('click'); await flushPromises();
      expect(api.put.mock.calls[0][1]).toMatchObject({ enabled: false, groups: [expect.objectContaining({ name: 'Weekend' })] });
    } finally { confirm.mockRestore(); }
  });

  it('shows the saved-rule preview on older plugins and treats a denied editor as a permission problem', async () => {
    api.get.mockRejectedValueOnce({ response: { data: { code: 'booking_unsupported' } } })
      .mockResolvedValueOnce(envelope({ currency: 'EUR', enabled: false, typeSummaries: {} }));
    const w = mountEditor(); await flushPromises();
    expect(w.text()).toContain('2.4.0'); expect(w.text()).toContain('Ordinary ticket prices apply');
    api.get.mockRejectedValueOnce({ response: { data: { code: 'booking_forbidden' } } });
    await w.setProps({ eventId: 'different' }); await flushPromises();
    expect(w.get('[role="alert"]').text()).toContain('permissions');
    expect(api.get).toHaveBeenCalledTimes(3);
  });
});

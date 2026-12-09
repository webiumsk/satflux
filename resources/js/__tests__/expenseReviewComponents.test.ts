import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { flushPromises, mount, type VueWrapper } from '@vue/test-utils';
import { createI18n } from 'vue-i18n';
import en from '@/locales/en.json';
import type { EvoluExpenseRow } from '@/evolu/expenseMap';
import type { BankTxApiRow } from '@/evolu/bankMap';

const mocks = vi.hoisted(() => ({ duplicates: vi.fn() }));
vi.mock('@/services/api', () => ({ invoicingApi: { expenses: { duplicateSuggestions: mocks.duplicates } } }));
vi.mock('@/evolu/companyShareRegistry', () => ({ companyShareRoutingKey: () => 'private', waitCompanyShareRegistryReady: async () => {} }));
vi.mock('@/evolu/ownerScope', () => ({ resolveMutationOwner: () => undefined }));
import ExpenseDuplicateWarning from '@/components/invoicing/ExpenseDuplicateWarning.vue';
import BankExpenseMatchModal from '@/components/invoicing/BankExpenseMatchModal.vue';
import ExpenseShowSidebar from '@/components/invoicing/ExpenseShowSidebar.vue';
import BankTransactionDetails from '@/components/invoicing/BankTransactionDetails.vue';

const draft = { external_number: 'INV-001', title: 'Hosting', issue_date: '2026-11-05', total: '19.00', currency: 'EUR' };
const expense = { id: 'expense-a', companyId: 'company-a', ownerId: 'owner-a', internalNumber: 'EXP001', externalNumber: 'INV-001',
  title: 'Hosting', issueDate: '2026-11-05', total: '19.00', currency: 'EUR', status: 'recorded', cancelledAt: null } as unknown as EvoluExpenseRow;
const suggestion = { expense: { id: 'expense-a', internal_number: 'EXP001', external_number: 'INV-001', title: 'Hosting',
  total: '19.00', currency: 'EUR', issue_date: '2026-11-05', status: 'recorded' }, reason: 'external_number' };
const global = () => ({ plugins: [createI18n({ legacy: false, locale: 'en', messages: { en } })],
  stubs: { RouterLink: { template: '<a><slot /></a>' } } });
let wrapper: VueWrapper | undefined;
beforeEach(() => { vi.useFakeTimers(); mocks.duplicates.mockReset(); mocks.duplicates.mockResolvedValue([]); });
afterEach(() => { wrapper?.unmount(); wrapper = undefined; vi.useRealTimers(); });

describe('expense review components', () => {
  it('opens a new received-credit form with a scoped source instead of the disabled placeholder', async () => {
    wrapper = mount(ExpenseShowSidebar, { props: {
      companyId: 'company-a', expenseId: 'expense-a', status: 'recorded', isOverdue: false,
      paidAt: null, total: '19.00', currency: 'EUR', hasAttachment: false, busy: false,
    }, global: {
      plugins: global().plugins,
      stubs: { RouterLink: { name: 'RouterLink', props: ['to'], template: '<a><slot /></a>' } },
    } });
    await wrapper.findAll('button').find(button => button.text().includes(en.invoicing.expense_show_issue_menu))!.trigger('click');
    const creditLink = wrapper.findAllComponents({ name: 'RouterLink' }).find(link => link.text() === en.invoicing.expense_show_issue_credit_note);
    expect(creditLink?.props('to')).toEqual({ name: 'invoicing-expense-new', params: { companyId: 'company-a' }, query: { credit_note: '1', source_expense: 'expense-a' } });
    await wrapper.setProps({ total: '-19.00' });
    expect(wrapper.findAllComponents({ name: 'RouterLink' }).some(link => link.text() === en.invoicing.expense_show_issue_credit_note)).toBe(false);
  });
  it('keeps local duplicate checks private and advisory', async () => {
    wrapper = mount(ExpenseDuplicateWarning, { props: { companyId: 'company-a', draft, localFirst: true,
      localRows: [expense], evolu: { appOwner: Promise.resolve({ id: 'owner-a' }) } as never }, global: global() });
    await vi.advanceTimersByTimeAsync(1); await flushPromises();
    expect(wrapper.text()).toContain(en.invoicing.expense_duplicate_warning);
    expect(wrapper.text()).toContain(en.invoicing.expense_duplicate_advisory);
    expect(wrapper.findAll('button')).toHaveLength(0);
    expect(mocks.duplicates).not.toHaveBeenCalled();
    await wrapper.setProps({ excludeId: 'expense-a' });
    await vi.advanceTimersByTimeAsync(1); await flushPromises();
    expect(wrapper.find('aside').exists()).toBe(false);
  });
  it('ignores an old company server response even when transport cancellation is ignored', async () => {
    let resolve!: (rows: unknown[]) => void;
    mocks.duplicates.mockReturnValueOnce(new Promise((done) => { resolve = done; }));
    wrapper = mount(ExpenseDuplicateWarning, { props: { companyId: 'company-a', draft, localFirst: false, localRows: [], evolu: null }, global: global() });
    await vi.advanceTimersByTimeAsync(301);
    await wrapper.setProps({ companyId: 'company-b' });
    resolve([suggestion]); await flushPromises();
    expect(wrapper.text()).not.toContain('EXP001');
    await vi.advanceTimersByTimeAsync(301); await flushPromises();
    expect(wrapper.text()).not.toContain('EXP001');
  });
  it('shows an advisory check failure without a save-blocking action', async () => {
    mocks.duplicates.mockRejectedValueOnce(new Error('synthetic unavailable'));
    wrapper = mount(ExpenseDuplicateWarning, { props: { companyId: 'company-a', draft, localFirst: false, localRows: [], evolu: null }, global: global() });
    await vi.advanceTimersByTimeAsync(301); await flushPromises();
    expect(wrapper.text()).toContain(en.invoicing.expense_duplicate_check_failed);
    expect(wrapper.findAll('button')).toHaveLength(0);
  });
  it('requires an explicit confirmation and keeps financial writes out of mounting/suggestion rendering', async () => {
    wrapper = mount(BankExpenseMatchModal, { props: {
      transaction: { id: 'tx-a', amount: '19.00', currency: 'EUR', variable_symbol: '001' } as BankTxApiRow,
      suggestions: [{ ...suggestion, reason: 'variable_symbol' } as never], loading: false, saving: false, error: '',
    }, global: global(), attachTo: document.body });
    await flushPromises();
    expect(wrapper.find('[role="dialog"]').attributes('aria-modal')).toBe('true');
    expect(wrapper.emitted('confirm')).toBeUndefined();
    await wrapper.find('button').trigger('click');
    expect(wrapper.emitted('confirm')).toEqual([['expense-a']]);
    wrapper.find('button').element.focus();
    expect(document.activeElement).toBe(wrapper.find('button').element);
    await wrapper.setProps({ saving: true });
    const panel = wrapper.find<HTMLElement>('[tabindex="-1"]').element;
    expect(document.activeElement).toBe(panel);
    const tab = new KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true });
    panel.dispatchEvent(tab);
    expect(tab.defaultPrevented).toBe(true);
    expect(document.activeElement).toBe(panel);
    await wrapper.find('[role="dialog"]').trigger('keydown', { key: 'Escape' });
    expect(wrapper.emitted('close')).toBeUndefined();
    expect(wrapper.findAll('button').every((button) => button.attributes('disabled') !== undefined)).toBe(true);
  });
  it('labels an amount-only card-payment candidate as weaker evidence and shows what identifies it', async () => {
    const reference = 'Card transaction of 19.00 EUR issued by Synthetic Cloud example.test';
    wrapper = mount(BankExpenseMatchModal, { props: {
      transaction: { id: 'tx-a', amount: '19.00', currency: 'EUR', booked_at: '2026-11-05T12:00:00Z', reference } as BankTxApiRow,
      suggestions: [{ expense: { ...suggestion.expense, supplier_name: 'Synthetic Cloud' }, reason: 'amount' } as never],
      loading: false, saving: false, error: '',
    }, global: global(), attachTo: document.body });
    await flushPromises();
    expect(wrapper.text()).toContain(reference);
    expect(wrapper.text()).toContain('Synthetic Cloud');
    expect(wrapper.text()).toContain(en.invoicing.bank_expense_reason_amount);
    expect(wrapper.text()).not.toContain(en.invoicing.bank_no_expense_suggestions);
    await wrapper.find('button').trigger('click');
    expect(wrapper.emitted('confirm')).toEqual([['expense-a']]);
  });
  it('keeps the calendar day of date-only values in a zone behind UTC and notes a kept paid date', async () => {
    const zone = process.env.TZ;
    process.env.TZ = 'America/Los_Angeles';
    try {
      wrapper = mount(BankExpenseMatchModal, { props: {
        transaction: { id: 'tx-a', amount: '19.00', currency: 'EUR', booked_at: '2026-11-07T20:00:00Z' } as BankTxApiRow,
        suggestions: [{ expense: { ...suggestion.expense, status: 'paid', paid_at: '2026-11-06' }, reason: 'amount' } as never],
        loading: false, saving: false, error: '',
      }, global: global(), attachTo: document.body });
      await flushPromises();
      expect(new Date('2026-11-05').getDate()).toBe(4);
      expect(wrapper.text()).toMatch(/19\.00 EUR\s+· 11\/05\/2026/);
      expect(wrapper.text()).toContain(en.invoicing.bank_expense_already_paid.replace('{date}', '11/06/2026'));
      expect(wrapper.text()).toContain('19.00 EUR · 11/07/2026');
    } finally {
      if (zone === undefined) delete process.env.TZ; else process.env.TZ = zone;
    }
  });
  it('reveals the full bank movement text on hover or focus and hides it again', async () => {
    const reference = 'Card transaction of 180.00 EUR issued by Synthetic Cloud example.test';
    wrapper = mount(BankTransactionDetails, { props: {
      transaction: { id: 'tx-a', amount: '180.00', currency: 'EUR', reference, counterparty_iban: 'SK0000000000000000000000' } as BankTxApiRow,
      label: 'Card transaction of 180.00 EUR issued by ...', summary: '-180.00 EUR · 06.12.2026',
    }, global: global(), attachTo: document.body });
    const tooltip = () => document.body.querySelector('[role="tooltip"]');
    expect(tooltip()).toBeNull();
    await wrapper.trigger('mouseenter');
    expect(tooltip()?.textContent).toContain(reference);
    expect(tooltip()?.textContent).toContain('SK0000000000000000000000');
    expect(tooltip()?.textContent).toContain('-180.00 EUR · 06.12.2026');
    expect(wrapper.find('button').attributes('aria-describedby')).toBe(tooltip()?.id);
    await wrapper.trigger('mouseleave');
    await vi.advanceTimersByTimeAsync(200);
    expect(tooltip()).toBeNull();
    await wrapper.find('button').trigger('focus');
    expect(tooltip()).not.toBeNull();
    await wrapper.find('button').trigger('keydown', { key: 'Escape' });
    expect(tooltip()).toBeNull();
    await wrapper.find('button').trigger('click');
    document.body.dispatchEvent(new Event('pointerdown', { bubbles: true }));
    await flushPromises();
    expect(tooltip()).toBeNull();
  });
  it('bounds the panel to the viewport, scrolls inside it and closes only on outside scrolling', async () => {
    wrapper = mount(BankTransactionDetails, { props: {
      transaction: { id: 'tx-a', amount: '180.00', currency: 'EUR', reference: 'Long synthetic description '.repeat(80) } as BankTxApiRow,
      label: 'Long synthetic description ...', summary: '-180.00 EUR',
    }, global: global(), attachTo: document.body });
    const tooltip = () => document.body.querySelector<HTMLElement>('[role="tooltip"]');
    vi.spyOn(wrapper.find('button').element, 'getBoundingClientRect').mockReturnValue({ left: 20, top: 100, bottom: 120 } as DOMRect);
    await wrapper.trigger('mouseenter');
    expect(tooltip()!.style.top).toBe('126px');
    expect(tooltip()!.style.maxHeight).toBe(`${window.innerHeight - 120 - 14}px`);
    expect(tooltip()!.className).toContain('overflow-y-auto');
    tooltip()!.dispatchEvent(new Event('scroll'));
    await flushPromises();
    expect(tooltip()).not.toBeNull();
    document.body.dispatchEvent(new Event('scroll'));
    await flushPromises();
    expect(tooltip()).toBeNull();
    vi.spyOn(wrapper.find('button').element, 'getBoundingClientRect')
      .mockReturnValue({ left: 20, top: window.innerHeight - 60, bottom: window.innerHeight - 40 } as DOMRect);
    await wrapper.trigger('mouseenter');
    expect(tooltip()!.style.bottom).toBe('66px');
    expect(tooltip()!.style.maxHeight).toBe(`${window.innerHeight - 60 - 14}px`);
  });
  it('makes an overflowing panel keyboard reachable and keeps it open while focus is inside', async () => {
    wrapper = mount(BankTransactionDetails, { props: {
      transaction: { id: 'tx-a', amount: '180.00', currency: 'EUR', reference: 'Long synthetic description '.repeat(80) } as BankTxApiRow,
      label: 'Long synthetic description ...', summary: '-180.00 EUR',
    }, global: global(), attachTo: document.body });
    const tooltip = () => document.body.querySelector<HTMLElement>('[role="tooltip"]');
    const button = wrapper.find('button').element;
    const heights = vi.spyOn(HTMLElement.prototype, 'scrollHeight', 'get').mockReturnValue(900);
    const client = vi.spyOn(HTMLElement.prototype, 'clientHeight', 'get').mockReturnValue(300);
    button.focus();
    await flushPromises();
    expect(tooltip()!.getAttribute('tabindex')).toBe('0');
    const tab = new KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true });
    button.dispatchEvent(tab);
    expect(tab.defaultPrevented).toBe(true);
    expect(document.activeElement).toBe(tooltip());
    await wrapper.trigger('mouseleave');
    await vi.advanceTimersByTimeAsync(400);
    expect(tooltip()).not.toBeNull();
    const back = new KeyboardEvent('keydown', { key: 'Tab', shiftKey: true, bubbles: true, cancelable: true });
    tooltip()!.dispatchEvent(back);
    expect(back.defaultPrevented).toBe(true);
    expect(document.activeElement).toBe(button);
    await vi.advanceTimersByTimeAsync(400);
    expect(tooltip()).not.toBeNull();
    tooltip()!.focus();
    const forward = new KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true });
    tooltip()!.dispatchEvent(forward);
    expect(forward.defaultPrevented).toBe(false);
    expect(document.activeElement).toBe(button);
    tooltip()!.focus();
    tooltip()!.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }));
    await flushPromises();
    expect(tooltip()).toBeNull();
    expect(document.activeElement).toBe(button);
    button.blur();
    button.focus();
    await flushPromises();
    tooltip()!.focus();
    tooltip()!.blur();
    await vi.advanceTimersByTimeAsync(400);
    expect(tooltip()).toBeNull();
    heights.mockReturnValue(100);
    button.blur();
    button.focus();
    await flushPromises();
    expect(tooltip()!.hasAttribute('tabindex')).toBe(false);
    const plain = new KeyboardEvent('keydown', { key: 'Tab', bubbles: true, cancelable: true });
    button.dispatchEvent(plain);
    expect(plain.defaultPrevented).toBe(false);
    heights.mockRestore(); client.mockRestore();
  });
  it('returns focus to the trigger when a resize or page scroll closes a focused panel, and leaves other focus alone', async () => {
    const other = document.createElement('input');
    document.body.appendChild(other);
    wrapper = mount(BankTransactionDetails, { props: {
      transaction: { id: 'tx-a', amount: '180.00', currency: 'EUR', reference: 'Long synthetic description '.repeat(80) } as BankTxApiRow,
      label: 'Long synthetic description ...', summary: '-180.00 EUR',
    }, global: global(), attachTo: document.body });
    const tooltip = () => document.body.querySelector<HTMLElement>('[role="tooltip"]');
    const button = wrapper.find('button').element;
    const heights = vi.spyOn(HTMLElement.prototype, 'scrollHeight', 'get').mockReturnValue(900);
    const client = vi.spyOn(HTMLElement.prototype, 'clientHeight', 'get').mockReturnValue(300);
    try {
      for (const closing of [() => window.dispatchEvent(new Event('resize')), () => document.body.dispatchEvent(new Event('scroll'))]) {
        button.focus();
        await flushPromises();
        tooltip()!.focus();
        expect(document.activeElement).toBe(tooltip());
        closing();
        await flushPromises();
        expect(tooltip()).toBeNull();
        expect(document.activeElement).toBe(button);
        await vi.advanceTimersByTimeAsync(400);
        expect(tooltip()).toBeNull();
        button.blur();
      }
      await wrapper.trigger('mouseenter');
      other.focus();
      window.dispatchEvent(new Event('resize'));
      await flushPromises();
      expect(tooltip()).toBeNull();
      expect(document.activeElement).toBe(other);
    } finally {
      heights.mockRestore(); client.mockRestore(); other.remove();
    }
  });
  it('keeps Enter and Space on the details trigger away from a surrounding keyboard-activated card', async () => {
    const onKeydown = vi.fn((event: KeyboardEvent) => event.preventDefault());
    const host = document.createElement('div');
    host.addEventListener('keydown', onKeydown);
    document.body.appendChild(host);
    wrapper = mount(BankTransactionDetails, { props: {
      transaction: { id: 'tx-a', amount: '180.00', currency: 'EUR', reference: 'Synthetic description' } as BankTxApiRow,
      label: 'Synthetic description', summary: '-180.00 EUR',
    }, global: global(), attachTo: host });
    for (const key of ['Enter', ' ']) {
      const event = new KeyboardEvent('keydown', { key, bubbles: true, cancelable: true });
      wrapper.find('button').element.dispatchEvent(event);
      expect(event.defaultPrevented).toBe(false);
    }
    expect(onKeydown).not.toHaveBeenCalled();
    wrapper.find('button').element.dispatchEvent(new KeyboardEvent('keydown', { key: 'Tab', bubbles: true }));
    expect(onKeydown).toHaveBeenCalledTimes(1);
    wrapper.unmount(); wrapper = undefined; host.remove();
  });
  it('renders plain text when a movement has nothing more to show', () => {
    wrapper = mount(BankTransactionDetails, { props: {
      transaction: { id: 'tx-a', amount: '100.00', currency: 'EUR' } as BankTxApiRow, label: '-', summary: '-100.00 EUR',
    }, global: global() });
    expect(wrapper.find('button').exists()).toBe(false);
    expect(wrapper.text()).toBe('-');
  });
});

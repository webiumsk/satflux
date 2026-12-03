import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import SendDocumentEmailModal from '../components/invoicing/SendDocumentEmailModal.vue';
import type { DocumentEmailPreview } from '../evolu/ephemeralBridge';

enableAutoUnmount(afterEach);

const api = vi.hoisted(() => ({
  preview: vi.fn(),
  send: vi.fn(),
  ephemeralPreview: vi.fn(),
  ephemeralSend: vi.fn(),
  recordFailure: vi.fn(),
  recordSent: vi.fn(),
}));

vi.mock('../evolu/localEmailAttention', () => ({
  EMAIL_ATTENTION_TIMEOUT_MS: 2500, recordLocalEmailFailure: api.recordFailure, recordLocalEmailSent: api.recordSent,
}));
vi.mock('../services/api', () => ({
  invoicingApi: { documents: { emailPreview: api.preview, sendEmail: api.send } },
}));
vi.mock('../evolu/ephemeralBridge', () => ({
  previewEphemeralEmail: api.ephemeralPreview, sendEphemeralEmail: api.ephemeralSend,
}));

const props = { open: true, companyId: 'company-a', documentId: 'invoice-a' };
const variants = {
  en: { subject: 'Invoice A', body: 'Hello' },
  sk: { subject: 'Faktúra A', body: 'Dobrý deň' },
  cs: { subject: 'Faktura A', body: 'Dobrý den' },
  de: { subject: 'Rechnung A', body: 'Guten Tag' },
  es: { subject: 'Factura A', body: 'Hola' },
};

function preview(): DocumentEmailPreview {
  return {
    ...variants.de, to: 'buyer@example.test', attachment_filename: 'invoice.pdf',
    locale: 'de', variants: structuredClone(variants),
  };
}

describe('invoice email language selection', () => {
  beforeEach(() => {
    vi.resetAllMocks();
    api.preview.mockResolvedValue(preview());
    api.send.mockResolvedValue({});
    api.ephemeralSend.mockResolvedValue({});
    api.recordSent.mockResolvedValue(true);
  });

  it('starts in the buyer language and sends the selected draft with the edited recipients', async () => {
    const wrapper = mount(SendDocumentEmailModal, { props });
    await flushPromises();

    const language = wrapper.get('select');
    expect(language.element.value).toBe('de');
    expect(language.findAll('option')).toHaveLength(5);
    expect(wrapper.get('textarea').element.value).toBe('Guten Tag');
    const [to, cc, bcc, subject] = wrapper.findAll('input');
    await to.setValue('office@example.test');
    await cc.setValue('copy@example.test');
    await bcc.setValue('archive@example.test');
    await language.setValue('cs');
    expect(subject.element.value).toBe('Faktura A');
    await subject.setValue('Edited subject');
    await wrapper.get('textarea').setValue('Edited body');
    await language.setValue('de');
    expect(wrapper.get('textarea').element.value).toBe('Guten Tag');
    await language.setValue('cs');
    expect(subject.element.value).toBe('Edited subject');
    expect(wrapper.get('textarea').element.value).toBe('Edited body');
    await wrapper.get('form').trigger('submit');
    expect(api.send).toHaveBeenCalledWith(props.companyId, props.documentId, {
      to: 'office@example.test', cc: 'copy@example.test', bcc: 'archive@example.test',
      subject: 'Edited subject', body: 'Edited body',
    });
    expect(api.preview).toHaveBeenCalledTimes(1);
  });

  it('offers the company draft alongside all five languages for a local invoice', async () => {
    const snapshot = { company: {}, contact: {}, document: {}, lines: [] };
    api.ephemeralPreview.mockResolvedValue({ ...preview(), body: 'Company greeting' });
    const wrapper = mount(SendDocumentEmailModal, {
      props: { ...props, ephemeralSnapshot: snapshot, bridgeCompanyId: 'bridge' },
    });
    await flushPromises();

    const language = wrapper.get('select');
    expect(language.element.value).toBe('company');
    expect(language.findAll('option')).toHaveLength(6);
    await wrapper.get('textarea').setValue('Edited greeting');
    await language.setValue('de');
    expect(wrapper.get('textarea').element.value).toBe('Guten Tag');
    await language.setValue('company');
    expect(wrapper.get('textarea').element.value).toBe('Edited greeting');
    await language.setValue('es');
    await wrapper.get('form').trigger('submit');
    expect(api.ephemeralSend).toHaveBeenCalledWith(snapshot, expect.objectContaining(variants.es), 'bridge');
    expect(api.ephemeralPreview).toHaveBeenCalledTimes(1);
    expect(api.preview).not.toHaveBeenCalled();
    await flushPromises();
    expect(api.recordSent).toHaveBeenCalledTimes(1);
    expect(wrapper.emitted('sent')?.[0]).toEqual([{
      companyId: props.companyId, documentId: props.documentId, email_sent_at: expect.any(String),
    }]);
  });

  it('discards earlier previews and clears recipients and drafts between invoices', async () => {
    let finishEarlierPreview!: (data: DocumentEmailPreview) => void;
    api.preview.mockReturnValueOnce(new Promise((resolve) => { finishEarlierPreview = resolve; }));
    const wrapper = mount(SendDocumentEmailModal, { props });
    await wrapper.setProps({ documentId: 'invoice-b' });
    await flushPromises();
    await wrapper.findAll('input')[2].setValue('archive@example.test');
    await wrapper.get('textarea').setValue('Edited for B');
    finishEarlierPreview({ ...preview(), to: 'wrong@example.test', body: 'Wrong invoice' });
    await flushPromises();
    expect(wrapper.findAll('input')[0].element.value).toBe('buyer@example.test');
    expect(wrapper.get('textarea').element.value).toBe('Edited for B');

    await wrapper.setProps({ open: false });
    await wrapper.setProps({ open: true, documentId: 'invoice-c' });
    await flushPromises();
    expect(wrapper.findAll('input')[2].element.value).toBe('');
    expect(wrapper.get('textarea').element.value).toBe('Guten Tag');
  });

  it.each(['success', 'failure'])('isolates a late send %s from the next document', async (outcome) => {
    let finish!: () => void;
    api.send.mockReturnValueOnce(new Promise((resolve, reject) => {
      finish = () => outcome === 'success'
        ? resolve({ email_sent_at: '2026-01-01T10:00:00Z' })
        : reject(new Error('Previous invoice failed'));
    }));
    const wrapper = mount(SendDocumentEmailModal, { props });
    await flushPromises();

    await wrapper.get('form').trigger('submit');
    await wrapper.get('form').trigger('submit');
    expect(api.send).toHaveBeenCalledTimes(1);
    expect(wrapper.findAll('button')[0].element.disabled).toBe(true);
    await wrapper.get('[role="dialog"]').trigger('click');
    expect(wrapper.emitted('close')).toBeUndefined();

    await wrapper.setProps({ open: false });
    await wrapper.setProps({ open: true, documentId: 'invoice-b' });
    await flushPromises();
    finish();
    await flushPromises();
    expect(wrapper.emitted('sent')).toBeUndefined();
    expect(wrapper.emitted('close')).toBeUndefined();
    expect(wrapper.text()).not.toContain('Previous invoice failed');
    expect(wrapper.get<HTMLButtonElement>('button[type="submit"]').element.disabled).toBe(false);
  });

  it.each(['switch', 'unmount'])('records the original local delivery once after %s', async (contextChange) => {
    const sentAt = '2026-01-01T10:00:00Z';
    let finish!: () => void;
    api.ephemeralPreview.mockResolvedValue(preview());
    api.ephemeralSend.mockReturnValueOnce(new Promise(resolve => {
      finish = () => resolve({ email_sent_at: sentAt });
    }));
    const wrapper = mount(SendDocumentEmailModal, {
      props: { ...props, ephemeralSnapshot: { company: {}, contact: {}, document: {}, lines: [] } },
    });
    await flushPromises();
    await wrapper.get('form').trigger('submit');
    if (contextChange === 'switch') {
      await wrapper.setProps({ companyId: 'company-b', documentId: 'invoice-b' });
    } else {
      wrapper.unmount();
    }
    finish();
    await flushPromises();
    expect(api.recordSent).toHaveBeenCalledOnce();
    expect(api.recordSent).toHaveBeenCalledWith(
      { companyId: 'company-a', documentId: 'invoice-a', email_sent_at: sentAt }, expect.any(String),
    );
    expect(api.recordFailure).not.toHaveBeenCalled();
    expect(wrapper.emitted('sent')).toBeUndefined();
    expect(wrapper.emitted('close')).toBeUndefined();
  });

  it('keeps confirmed delivery successful if the local worker stalls', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    try {
      let release!: () => void;
      api.recordSent.mockReturnValueOnce(new Promise(resolve => { release = () => resolve(true); }));
      api.ephemeralPreview.mockResolvedValue(preview());
      const wrapper = mount(SendDocumentEmailModal, {
        props: { ...props, ephemeralSnapshot: { company: {}, contact: {}, document: {}, lines: [] } },
      });
      await flushPromises();
      await wrapper.get('form').trigger('submit');
      await vi.advanceTimersByTimeAsync(2501);
      expect(wrapper.emitted('sent')).toHaveLength(1);
      expect(wrapper.emitted('close')).toHaveLength(1);
      expect(api.recordFailure).not.toHaveBeenCalled();
      release();
      await flushPromises();
      expect(api.recordSent).toHaveBeenCalledOnce();
    } finally {
      vi.useRealTimers();
    }
  });

  it('records a late local delivery failure against the original invoice', async () => {
    let failDelivery!: (error: Error) => void;
    api.ephemeralPreview.mockResolvedValue(preview());
    api.ephemeralSend.mockReturnValueOnce(new Promise((_, reject) => { failDelivery = reject; }));
    const wrapper = mount(SendDocumentEmailModal, {
      props: { ...props, ephemeralSnapshot: { company: {}, contact: {}, document: {}, lines: [] } },
    });
    await flushPromises();
    await wrapper.get('form').trigger('submit');
    await wrapper.setProps({ companyId: 'company-b', documentId: 'invoice-b' });
    await flushPromises();
    failDelivery(new Error('Delivery failed'));
    await flushPromises();
    expect(api.recordSent).not.toHaveBeenCalled();
    expect(api.recordFailure).toHaveBeenCalledOnce();
    expect(api.recordFailure).toHaveBeenCalledWith('company-a', 'invoice-a', expect.any(String));
    expect(wrapper.text()).not.toContain('Delivery failed');
    expect(wrapper.emitted('sent')).toBeUndefined();
  });

  it('only makes returned language drafts selectable', async () => {
    api.preview.mockResolvedValue({
      ...preview(), locale: 'de', variants: { en: variants.en, de: variants.de },
    });
    const wrapper = mount(SendDocumentEmailModal, { props });
    await flushPromises();
    expect(wrapper.get('select').findAll('option').map(option => option.element.value)).toEqual(['en', 'de']);
    await wrapper.get('select').setValue('en');
    expect(wrapper.get('textarea').element.value).toBe('Hello');
  });

  it('keeps older previews editable when language variants are unavailable', async () => {
    api.preview.mockResolvedValue({
      to: 'buyer@example.test', subject: 'Legacy', body: 'Original', attachment_filename: 'invoice.pdf',
    });
    const wrapper = mount(SendDocumentEmailModal, { props });
    await flushPromises();
    expect(wrapper.find('select').exists()).toBe(false);
    await wrapper.get('textarea').setValue('Manual edit');
    await wrapper.get('form').trigger('submit');
    expect(api.send).toHaveBeenCalledWith(props.companyId, props.documentId,
      expect.objectContaining({ subject: 'Legacy', body: 'Manual edit' }));
  });
});

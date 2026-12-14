import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import StoreSettings from '../components/stores/StoreSettings.vue';
import StoreSettingsCheckout from '../components/stores/StoreSettingsCheckout.vue';
import { speedPolicyOptions } from '../utils/speedPolicyOptions';
import { storefrontLanguageOptions } from '../utils/storefrontLanguageOptions';

const mocks = vi.hoisted(() => ({
  get: vi.fn(),
  update: vi.fn(),
  clear: vi.fn(),
  success: vi.fn(),
  error: vi.fn(),
}));
vi.mock('vue-i18n', async importOriginal => ({ ...(await importOriginal<typeof import('vue-i18n')>()), useI18n: () => ({ t: (key: string) => key }) }));
vi.mock('vue-router', () => ({ useRouter: () => ({}), useRoute: () => ({ query: {} }) }));
vi.mock('../composables/useEffectiveAccess', () => ({ useEffectiveAccess: () => ({ hasFeature: () => true }) }));
vi.mock('../store/stores', () => ({ useStoresStore: () => ({}) }));
vi.mock('../store/flash', () => ({ useFlashStore: () => mocks }));
vi.mock('../services/api', () => ({ storesApi: { settings: { get: mocks.get, update: mocks.update } } }));
vi.mock('../components/stores/UpgradeModal.vue', () => ({ default: { template: '<div />' } }));

enableAutoUnmount(afterEach);
beforeEach(() => {
  vi.clearAllMocks();
  mocks.update.mockResolvedValue({});
});

async function settings(response: Record<string, unknown>) {
  mocks.get.mockResolvedValue({ name: 'Synthetic store', ...response });
  const wrapper = mount(StoreSettings, {
    props: { store: { id: 'synthetic-local-uuid' } },
    attachTo: document.body,
    global: { stubs: {
      StoreSettingsGeneral: true, StoreSettingsRates: true, StoreSettingsCheckout: true,
      StoreSettingsLightning: true, StoreSettingsEmailRules: true, StoreSettingsPayment: true,
      UpgradeModal: true, Select: true, ProPlanBadge: true,
    } },
  });
  await flushPromises();
  return wrapper;
}

async function savedPayload(wrapper: Awaited<ReturnType<typeof settings>>) {
  (wrapper.get('form').element as HTMLFormElement).requestSubmit();
  await flushPromises();
  expect(mocks.update).toHaveBeenCalledOnce();
  return mocks.update.mock.calls[0][1] as Record<string, unknown>;
}

const key = (name: string) => name;

describe('on-chain confirmation policy options', () => {
  it('offers the policies BTCPay 2.5.0 applies, fastest first', () => {
    expect(speedPolicyOptions(key, 'MediumSpeed')).toEqual([
      { label: 'stores.settings_speed_policy_medium', value: 'MediumSpeed' },
      { label: 'stores.settings_speed_policy_low_medium', value: 'LowMediumSpeed' },
      { label: 'stores.settings_speed_policy_low', value: 'LowSpeed' },
    ]);
    for (const stored of [null, undefined, 'LowMediumSpeed', 'LowSpeed']) {
      expect(speedPolicyOptions(key, stored).map(option => option.value)).toEqual(['MediumSpeed', 'LowMediumSpeed', 'LowSpeed']);
    }
  });

  it('keeps the retired zero-confirmation policy visible only for a store that still has it', () => {
    expect(speedPolicyOptions(key, 'HighSpeed')[0]).toEqual({ label: 'stores.settings_speed_policy_high_legacy', value: 'HighSpeed' });
    expect(speedPolicyOptions(key, 'HighSpeed')).toHaveLength(4);
  });
});

describe('store settings on either BTCPay generation', () => {
  it('stops sending the checkout language and Payjoin once the host no longer applies them', async () => {
    const wrapper = await settings({ default_lang: 'en', capabilities: { checkout_language: false } });
    expect(wrapper.findComponent({ name: 'StoreSettingsCheckout' }).props('checkoutLanguageSupported')).toBe(false);
    const payload = await savedPayload(wrapper);
    for (const field of ['default_lang', 'auto_detect_language', 'pay_join_enabled']) {
      expect(payload).not.toHaveProperty(field);
    }
    expect(payload).not.toHaveProperty('capabilities');
    expect(payload.html_title).toBe('');
  });

  it('keeps editing the checkout language on a host that still applies it', async () => {
    const wrapper = await settings({ default_lang: 'sk-SK', auto_detect_language: true, capabilities: { checkout_language: true } });
    expect(wrapper.findComponent({ name: 'StoreSettingsCheckout' }).props('checkoutLanguageSupported')).toBe(true);
    const payload = await savedPayload(wrapper);
    expect(payload).toMatchObject({ default_lang: 'sk-SK', auto_detect_language: true, pay_join_enabled: false });
  });

  it('treats a response without capabilities as a host that dropped the checkout language', async () => {
    const wrapper = await settings({ default_lang: 'sk-SK' });
    expect(wrapper.findComponent({ name: 'StoreSettingsCheckout' }).props('checkoutLanguageSupported')).toBe(false);
  });

  it('falls back to one confirmation and never offers zero confirmations to a store without it', async () => {
    const wrapper = await settings({ speed_policy: null });
    const payment = wrapper.findComponent({ name: 'StoreSettingsPayment' });
    expect(payment.props('form').speed_policy).toBe('MediumSpeed');
    expect(payment.props('legacyZeroConfirmation')).toBe(false);
    expect((payment.props('speedPolicyOptions') as { value: string }[]).map(option => option.value)).toEqual(['MediumSpeed', 'LowMediumSpeed', 'LowSpeed']);
    expect((await savedPayload(wrapper)).speed_policy).toBe('MediumSpeed');
  });

  it('round trips a stored two-confirmation policy', async () => {
    const wrapper = await settings({ speed_policy: 'LowMediumSpeed' });
    expect((await savedPayload(wrapper)).speed_policy).toBe('LowMediumSpeed');
  });

  it('shows a stored zero-confirmation policy with its explanation instead of silently changing it', async () => {
    const wrapper = await settings({ speed_policy: 'HighSpeed' });
    const payment = wrapper.findComponent({ name: 'StoreSettingsPayment' });
    expect(payment.props('legacyZeroConfirmation')).toBe(true);
    expect((payment.props('speedPolicyOptions') as { value: string }[])[0].value).toBe('HighSpeed');
    expect((await savedPayload(wrapper)).speed_policy).toBe('HighSpeed');
  });
});

describe('confirmation choices after a save', () => {
  const policies = (wrapper: Awaited<ReturnType<typeof settings>>) => {
    const payment = wrapper.findComponent({ name: 'StoreSettingsPayment' });
    return {
      legacy: payment.props('legacyZeroConfirmation'),
      values: (payment.props('speedPolicyOptions') as { value: string }[]).map(option => option.value),
    };
  };

  it('drops the retired policy and its hint once the store saved another one', async () => {
    const wrapper = await settings({ speed_policy: 'HighSpeed' });
    wrapper.findComponent({ name: 'StoreSettingsPayment' }).props('form').speed_policy = 'MediumSpeed';
    mocks.update.mockResolvedValue({ speed_policy: 'MediumSpeed' });
    expect((await savedPayload(wrapper)).speed_policy).toBe('MediumSpeed');
    expect(policies(wrapper)).toEqual({ legacy: false, values: ['MediumSpeed', 'LowMediumSpeed', 'LowSpeed'] });
  });

  it.each([
    ['falls back to the saved policy when the form returned to the retired one', 'HighSpeed', 'MediumSpeed'],
    ['keeps a choice that is still offered', 'LowSpeed', 'LowSpeed'],
  ])('after an edit during the save, %s', async (_name, editedDuringSave, expected) => {
    const wrapper = await settings({ speed_policy: 'HighSpeed' });
    const form = wrapper.findComponent({ name: 'StoreSettingsPayment' }).props('form');
    form.speed_policy = 'MediumSpeed';
    let finishSave!: (saved: Record<string, unknown>) => void;
    mocks.update.mockReturnValue(new Promise(resolve => { finishSave = resolve; }));
    (wrapper.get('form').element as HTMLFormElement).requestSubmit();
    await flushPromises();
    expect(mocks.update.mock.calls[0][1].speed_policy).toBe('MediumSpeed');

    form.speed_policy = editedDuringSave;
    finishSave({ speed_policy: 'MediumSpeed' });
    await flushPromises();

    expect(policies(wrapper)).toEqual({ legacy: false, values: ['MediumSpeed', 'LowMediumSpeed', 'LowSpeed'] });
    expect(wrapper.findComponent({ name: 'StoreSettingsPayment' }).props('form').speed_policy).toBe(expected);
  });

  it('keeps the loaded choices when the save fails', async () => {
    const wrapper = await settings({ speed_policy: 'HighSpeed' });
    wrapper.findComponent({ name: 'StoreSettingsPayment' }).props('form').speed_policy = 'MediumSpeed';
    mocks.update.mockRejectedValue(new Error('synthetic save failure'));
    await savedPayload(wrapper);
    expect(mocks.error).toHaveBeenCalledOnce();
    expect(policies(wrapper)).toEqual({ legacy: true, values: ['HighSpeed', 'MediumSpeed', 'LowMediumSpeed', 'LowSpeed'] });
  });

  it('keeps the loaded choices when the save did not carry a policy', async () => {
    const wrapper = await settings({ speed_policy: 'HighSpeed' });
    mocks.update.mockResolvedValue({ speed_policy: null });
    await savedPayload(wrapper);
    expect(policies(wrapper).legacy).toBe(true);
  });
});

describe('checkout tab language controls', () => {
  function checkout(checkoutLanguageSupported: boolean, storefrontLanguageSupported = false) {
    return mount(StoreSettingsCheckout, {
      props: {
        form: { receipt: { enabled: true, show_qr: true, show_payments: true }, payment_method_criteria: [] } as never,
        canEditCheckoutOptions: true,
        defaultPaymentMethodOptions: [],
        paymentMethodCriteriaTypeOptions: [],
        defaultLangOptions: [],
        checkoutLanguageSupported,
        storefrontLanguageSupported,
        storefrontLanguageOptions: [],
      },
      global: { stubs: { Select: true, ProPlanBadge: true } },
    });
  }

  it('offers the language controls while the host applies them', () => {
    const wrapper = checkout(true);
    expect(wrapper.find('#auto_detect_language').exists()).toBe(true);
    expect(wrapper.find('#default_lang').exists()).toBe(true);
    expect(wrapper.find('[data-testid="checkout-language-managed"]').exists()).toBe(false);
  });

  it('replaces them with an explanation on BTCPay 2.5.0 and keeps the other controls', () => {
    const wrapper = checkout(false);
    expect(wrapper.find('#auto_detect_language').exists()).toBe(false);
    expect(wrapper.find('#default_lang').exists()).toBe(false);
    expect(wrapper.get('[data-testid="checkout-language-managed"]').text()).toBe('stores.settings_checkout_language_managed');
    expect(wrapper.find('#html_title').exists()).toBe(true);
    expect(wrapper.find('#storefront_language').exists()).toBe(false);
  });

  it('offers the storefront language where the BTCPay 2.5.0 host exposes it', () => {
    const wrapper = checkout(false, true);
    expect(wrapper.find('#storefront_language').exists()).toBe(true);
    expect(wrapper.find('[data-testid="checkout-language-managed"]').exists()).toBe(false);
    expect(wrapper.find('#default_lang').exists()).toBe(false);
    expect(wrapper.find('#auto_detect_language').exists()).toBe(false);
  });

  it('keeps the legacy controls on a host that still applies them', () => {
    const wrapper = checkout(true, true);
    expect(wrapper.find('#default_lang').exists()).toBe(true);
    expect(wrapper.find('#storefront_language').exists()).toBe(false);
  });
});

describe('storefront language choices', () => {
  const named = (name: string, values?: Record<string, unknown>) => (values ? `${name}:${String(values.language)}` : name);
  const installed = [{ name: 'English', code: 'en' }, { name: 'Slovak', code: 'sk-SK' }];

  it('lists the server language first, then the installed translations by name', () => {
    expect(storefrontLanguageOptions(named, {
      storefront_language: 'Slovak', storefront_server_language: 'English', storefront_languages: installed,
    })).toEqual([
      { label: 'stores.settings_storefront_language_default_named:English', value: '' },
      { label: 'English', value: 'English' },
      { label: 'Slovak', value: 'Slovak' },
    ]);
  });

  it('keeps a stored language nobody installed, marked as such', () => {
    const options = storefrontLanguageOptions(named, {
      storefront_language: 'sk-SK', storefront_server_language: null, storefront_languages: installed,
    });
    expect(options[0]).toEqual({ label: 'stores.settings_storefront_language_default', value: '' });
    expect(options.at(-1)).toEqual({ label: 'stores.settings_storefront_language_not_installed:sk-SK', value: 'sk-SK' });
  });

  it('survives a host that reports nothing', () => {
    expect(storefrontLanguageOptions(named, null)).toHaveLength(1);
    expect(storefrontLanguageOptions(named, { storefront_languages: [installed[0], installed[0]] })).toHaveLength(2);
  });
});

describe('saving the storefront language', () => {
  const host = {
    capabilities: { checkout_language: false, storefront_language: true },
    storefront_language: 'Slovak',
    storefront_server_language: 'English',
    storefront_languages: [{ name: 'English', code: 'en' }, { name: 'Slovak', code: 'sk-SK' }],
  };
  type Form = { settingsForm: { storefront_language: string } };
  const form = (wrapper: Awaited<ReturnType<typeof settings>>) => (wrapper.vm as unknown as Form).settingsForm;

  it('loads the stored language and sends nothing while it is unchanged', async () => {
    const wrapper = await settings(host);
    expect(form(wrapper).storefront_language).toBe('Slovak');
    expect(await savedPayload(wrapper)).not.toHaveProperty('storefront_language');
  });

  it('sends a changed language, and an empty value for the server language', async () => {
    const wrapper = await settings(host);
    form(wrapper).storefront_language = '';
    mocks.update.mockResolvedValue({ ...host, storefront_language: null });
    expect((await savedPayload(wrapper)).storefront_language).toBe('');

    // The save became the new baseline: saving again sends nothing.
    mocks.update.mockClear();
    expect(await savedPayload(wrapper)).not.toHaveProperty('storefront_language');
  });

  async function failedSave(wrapper: Awaited<ReturnType<typeof settings>>, error: unknown) {
    mocks.update.mockRejectedValueOnce(error);
    await savedPayload(wrapper);
    mocks.update.mockClear();
  }

  it('sends the language again after a save that may have stored it failed', async () => {
    const wrapper = await settings(host);
    form(wrapper).storefront_language = 'English';
    // The host takes the language first; the store update after it failed.
    await failedSave(wrapper, { response: { status: 500, data: { message: 'BTCPay Server error (HTTP 500)' } } });

    // Back to the loaded value: without the resend the store would keep English.
    form(wrapper).storefront_language = 'Slovak';
    expect((await savedPayload(wrapper)).storefront_language).toBe('Slovak');

    // Confirmed by the successful save: unchanged again means not sent.
    mocks.update.mockClear();
    expect(await savedPayload(wrapper)).not.toHaveProperty('storefront_language');
  });

  it('keeps trusting the loaded language when the host refused the new one', async () => {
    const wrapper = await settings(host);
    form(wrapper).storefront_language = 'English';
    await failedSave(wrapper, { response: { status: 422, data: { errors: { storefront_language: ['not installed'] } } } });

    form(wrapper).storefront_language = 'Slovak';
    expect(await savedPayload(wrapper)).not.toHaveProperty('storefront_language');
  });

  it('never sends the language to a host that does not expose it', async () => {
    const wrapper = await settings({ capabilities: { checkout_language: false, storefront_language: false } });
    form(wrapper).storefront_language = 'Slovak';
    expect(await savedPayload(wrapper)).not.toHaveProperty('storefront_language');
  });
});

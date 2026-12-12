import { enableAutoUnmount, flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import BillingSuccess from '../pages/BillingSuccess.vue';

const mocks = vi.hoisted(() => ({
  query: {} as Record<string, string | string[]>,
  get: vi.fn(),
  fetchUser: vi.fn(),
}));
vi.mock('vue-router', () => ({ useRoute: () => ({ query: mocks.query }) }));
vi.mock('../store/auth', () => ({ useAuthStore: () => ({ isAuthenticated: true, fetchUser: mocks.fetchUser }) }));
vi.mock('../services/api', () => ({ default: { get: mocks.get } }));

enableAutoUnmount(afterEach);
beforeEach(() => {
  vi.clearAllMocks();
  mocks.get.mockResolvedValue({ data: { activated: true } });
});

async function page(query: Record<string, string | string[]>) {
  mocks.query = query;
  const wrapper = mount(BillingSuccess, {
    global: { stubs: { PublicHeader: true, AppFooter: true, RouterLink: true } },
  });
  await flushPromises();
  return wrapper;
}

describe('subscription return page', () => {
  it.each([
    ['BTCPay 2.5.0 parameter', { planCheckoutId: 'checkout_1' }],
    ['legacy parameter', { checkoutPlanId: 'checkout_1' }],
    ['both parameters agreeing', { planCheckoutId: 'checkout_1', checkoutPlanId: 'checkout_1' }],
  ])('activates through the backend with the %s', async (_name, query) => {
    const wrapper = await page(query);
    expect(mocks.get).toHaveBeenCalledExactlyOnceWith('/subscriptions/success', { params: { planCheckoutId: 'checkout_1' } });
    expect(mocks.fetchUser).toHaveBeenCalledOnce();
    expect(wrapper.text()).toContain('Subscription Activated!');
  });

  it('shows an error and asks the backend nothing when the link names two checkouts', async () => {
    const wrapper = await page({ planCheckoutId: 'checkout_new', checkoutPlanId: 'checkout_old' });
    expect(mocks.get).not.toHaveBeenCalled();
    expect(mocks.fetchUser).not.toHaveBeenCalled();
    expect(wrapper.text()).toContain('Subscription Activation Failed');
    expect(wrapper.text()).toContain('This link names two different checkouts.');
    expect(wrapper.text()).not.toContain('Subscription Activated!');
  });

  it('stays on the initiated notice without an identifier', async () => {
    const wrapper = await page({});
    expect(mocks.get).not.toHaveBeenCalled();
    expect(wrapper.text()).toContain('Subscription Initiated!');
  });
});

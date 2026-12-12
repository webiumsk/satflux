import { describe, expect, it } from 'vitest';
import { planCheckoutIdFromQuery } from '../utils/planCheckoutId';

describe('planCheckoutIdFromQuery', () => {
  it('reads the BTCPay 2.5.0 parameter', () => {
    expect(planCheckoutIdFromQuery({ planCheckoutId: 'checkout_new' })).toBe('checkout_new');
  });

  it('reads the parameter older BTCPay hosts append', () => {
    expect(planCheckoutIdFromQuery({ checkoutPlanId: 'checkout_old' })).toBe('checkout_old');
  });

  it('prefers the new parameter when both are present', () => {
    expect(planCheckoutIdFromQuery({ planCheckoutId: 'checkout_new', checkoutPlanId: 'checkout_old' })).toBe('checkout_new');
  });

  it('uses the first value of a repeated parameter', () => {
    expect(planCheckoutIdFromQuery({ planCheckoutId: ['checkout_first', 'checkout_second'] })).toBe('checkout_first');
  });

  it('returns null without a usable identifier', () => {
    expect(planCheckoutIdFromQuery({})).toBeNull();
    expect(planCheckoutIdFromQuery({ planCheckoutId: '' })).toBeNull();
    expect(planCheckoutIdFromQuery({ planCheckoutId: null })).toBeNull();
  });
});

import { describe, expect, it } from 'vitest';
import { planCheckoutIdFromQuery } from '../utils/planCheckoutId';

describe('planCheckoutIdFromQuery', () => {
  it('reads the BTCPay 2.5.0 parameter', () => {
    expect(planCheckoutIdFromQuery({ planCheckoutId: 'checkout_new' })).toEqual({ status: 'found', id: 'checkout_new' });
  });

  it('reads the parameter older BTCPay hosts append', () => {
    expect(planCheckoutIdFromQuery({ checkoutPlanId: 'checkout_old' })).toEqual({ status: 'found', id: 'checkout_old' });
  });

  it('accepts both parameters when they name the same checkout', () => {
    expect(planCheckoutIdFromQuery({ planCheckoutId: 'checkout_same', checkoutPlanId: 'checkout_same' })).toEqual({ status: 'found', id: 'checkout_same' });
    expect(planCheckoutIdFromQuery({ planCheckoutId: ['checkout_same', 'checkout_same'] })).toEqual({ status: 'found', id: 'checkout_same' });
  });

  it('reports a conflict instead of preferring one of two different checkouts', () => {
    expect(planCheckoutIdFromQuery({ planCheckoutId: 'checkout_new', checkoutPlanId: 'checkout_old' })).toEqual({ status: 'conflict' });
    expect(planCheckoutIdFromQuery({ planCheckoutId: ['checkout_first', 'checkout_second'] })).toEqual({ status: 'conflict' });
    expect(planCheckoutIdFromQuery({ checkoutPlanId: ['checkout_first', 'checkout_second'] })).toEqual({ status: 'conflict' });
  });

  it('ignores an empty alias next to a usable one', () => {
    expect(planCheckoutIdFromQuery({ planCheckoutId: '', checkoutPlanId: 'checkout_old' })).toEqual({ status: 'found', id: 'checkout_old' });
    expect(planCheckoutIdFromQuery({ planCheckoutId: 'checkout_new', checkoutPlanId: null })).toEqual({ status: 'found', id: 'checkout_new' });
  });

  it('reports a missing identifier', () => {
    expect(planCheckoutIdFromQuery({})).toEqual({ status: 'missing' });
    expect(planCheckoutIdFromQuery({ planCheckoutId: '' })).toEqual({ status: 'missing' });
    expect(planCheckoutIdFromQuery({ planCheckoutId: null })).toEqual({ status: 'missing' });
  });
});

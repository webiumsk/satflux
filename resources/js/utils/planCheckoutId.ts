import type { LocationQuery } from 'vue-router';

/**
 * Reads the BTCPay plan checkout ID from the subscription return URL.
 *
 * BTCPay 2.5.0 renamed the parameter from `checkoutPlanId` to `planCheckoutId`;
 * the new name wins when a URL carries both.
 */
export function planCheckoutIdFromQuery(query: LocationQuery): string | null {
  for (const name of ['planCheckoutId', 'checkoutPlanId']) {
    const raw = query[name];
    const value = Array.isArray(raw) ? raw[0] : raw;
    if (typeof value === 'string' && value !== '') {
      return value;
    }
  }

  return null;
}

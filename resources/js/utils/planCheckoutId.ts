import type { LocationQuery } from 'vue-router';

export type PlanCheckoutIdResult =
  | { status: 'found'; id: string }
  | { status: 'missing' }
  | { status: 'conflict' };

/**
 * Reads the BTCPay plan checkout ID from the subscription return URL.
 *
 * BTCPay 2.5.0 renamed the parameter from `checkoutPlanId` to `planCheckoutId`.
 * Either name is accepted, and both may agree. A URL naming two different
 * checkouts is a conflict: the page reports it instead of choosing one, as
 * `GET /api/subscriptions/success` does.
 */
export function planCheckoutIdFromQuery(query: LocationQuery): PlanCheckoutIdResult {
  const ids = new Set<string>();
  for (const name of ['planCheckoutId', 'checkoutPlanId']) {
    const raw = query[name];
    for (const value of Array.isArray(raw) ? raw : [raw]) {
      if (typeof value === 'string' && value !== '') {
        ids.add(value);
      }
    }
  }

  if (ids.size === 0) {
    return { status: 'missing' };
  }
  if (ids.size > 1) {
    return { status: 'conflict' };
  }

  return { status: 'found', id: [...ids][0] };
}

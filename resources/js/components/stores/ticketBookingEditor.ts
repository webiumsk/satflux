export interface BookingGroup {
  id: string;
  name: string;
  arrival: string | null;
  departure: string | null;
  freeChildren: number;
  perAdult: boolean;
  includeLodging: boolean;
}
export interface BookingPool {
  id: string;
  name: string;
  kind: 'beds' | 'room';
  units: { id: string; capacity: number }[];
}
export interface BookingOffer {
  ticketTypeId: string;
  groupId: string | null;
  role: 'adult' | 'child' | 'standard';
  maxAge: number | null;
  poolId: string | null;
  lodgingPrice: string;
}
export interface BookingDraft {
  enabled: boolean;
  revision: string;
  groups: BookingGroup[];
  pools: BookingPool[];
  offers: BookingOffer[];
}
export interface BookingEditor extends BookingDraft {
  version: number;
  currency: string;
  ticketTypes: { id: string; name: string; price: number; active: boolean }[];
}
export interface BookingQuote {
  currency: string;
  totalText: string;
  lines: { ticketTypeId: string; quantity: number; total: number; discount: number; discountedQuantity: number; freeQuantity: number }[];
}

// Keep the editor's transient values while projecting only applicable fields for the provider.
export function draftPayload(editor: BookingEditor): BookingDraft {
  return {
    enabled: editor.enabled,
    revision: editor.revision,
    groups: editor.groups.map(group => ({ ...group, arrival: group.arrival || null, departure: group.departure || null })),
    pools: editor.pools.map(pool => ({ ...pool, units: pool.units.map(unit => ({ ...unit })) })),
    offers: editor.offers.map(offer => {
      const role = offer.groupId ? offer.role : 'standard';
      const poolId = offer.groupId ? offer.poolId : null;
      return { ...offer, role, poolId, maxAge: role === 'child' ? offer.maxAge : null, lodgingPrice: poolId ? offer.lodgingPrice.replace(',', '.') : '0' };
    }),
  };
}

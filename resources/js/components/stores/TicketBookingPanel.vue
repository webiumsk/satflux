<template>
  <section class="space-y-5 p-4 sm:p-6">
    <div>
      <h3 class="text-lg font-semibold text-white">{{ t('tickets.booking.title') }}</h3>
      <p class="mt-1 text-sm text-gray-300">{{ t('tickets.booking.configure') }}</p>
    </div>
    <details class="rounded-xl border border-gray-700 px-4 py-3">
      <summary class="cursor-pointer font-medium text-indigo-300">{{ t('tickets.booking.guide') }}</summary>
      <dl class="mt-4 space-y-3 text-sm">
        <div v-for="kind in ['meetup', 'conference', 'stay']" :key="kind">
          <dt class="font-semibold text-white">{{ t('tickets.booking.' + kind) }}</dt>
          <dd class="mt-1 text-gray-300">{{ t('tickets.booking.' + kind + '_help') }}</dd>
        </div>
      </dl>
    </details>

    <p v-if="loading" role="status" class="text-gray-300">{{ t('common.loading') }}</p>
    <div v-else-if="loadError || !policy?.enabled" class="space-y-3">
      <p role="status" class="text-sm text-gray-300">{{ t('tickets.booking.' + (loadError || 'disabled')) }}</p>
      <button type="button" class="booking-button" @click="load">{{ t('common.refresh') }}</button>
    </div>
    <template v-else>
      <form class="space-y-4" @submit.prevent="calculate">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <h4 class="font-semibold text-white">{{ t('tickets.booking.sample') }}</h4>
          <button type="button" class="booking-button" @click="load">{{ t('common.refresh') }}</button>
        </div>
        <p class="text-sm text-gray-300">{{ t('tickets.booking.sample_help') }}</p>
        <p v-for="warning in warnings" :key="warning.key + warning.group" class="rounded-lg bg-amber-900/30 p-3 text-sm text-amber-200">
          {{ t('tickets.booking.' + warning.key, { group: warning.group }) }}
        </p>
        <div v-for="row in rows" :key="row.id" class="flex flex-wrap items-center justify-between gap-4 rounded-xl border border-gray-700 p-4">
          <div class="min-w-0 flex-1 space-y-1 break-words">
            <h5 class="font-semibold text-white">{{ row.name }}</h5>
            <p class="text-sm text-gray-300">
              {{ row.groupName || t('tickets.booking.ordinary') }}
              <template v-if="row.groupName"> · {{ t('tickets.booking.' + row.role) }}</template>
              <template v-if="row.maxAge !== null"> · {{ t('tickets.booking.age', { age: row.maxAge }) }}</template>
            </p>
            <p v-if="row.freeChildren > 0" class="text-sm text-gray-300">
              {{ t('tickets.booking.' + (row.perAdult ? 'per_adult' : 'per_order'), { count: row.freeChildren }) }}
            </p>
            <p v-if="row.poolName" class="text-sm text-gray-300">
              {{ row.poolName }} · {{ t('tickets.booking.' + (row.poolKind === 'room' ? 'room' : 'beds')) }}
              <template v-if="row.startNight && row.endNightExclusive"> · {{ date(row.startNight) }} – {{ date(row.endNightExclusive) }}</template>
            </p>
            <p class="text-sm text-gray-200">
              {{ money(row.basePrice, policy.currency) }}
              <template v-if="row.lodgingPrice > 0">
                + {{ t('tickets.booking.supplement', { price: money(row.lodgingPrice, policy.currency) }) }}
              </template>
            </p>
            <p v-if="row.role === 'child' && row.freeChildren > 0 && row.lodgingPrice > 0" class="text-sm text-gray-300">
              {{ t('tickets.booking.' + (row.includeLodging ? 'covered' : 'extra')) }}
            </p>
            <p v-if="row.available === 0" class="text-sm text-amber-200">{{ t('tickets.booking.no_places') }}</p>
          </div>
          <label class="flex flex-col gap-1 text-sm text-gray-300">
            <span>{{ t('tickets.booking.quantity') }}<span class="sr-only"> · {{ row.name }}</span></span>
            <input v-model.number="counts[row.id]" type="number" step="1" min="0" :max="Math.min(row.available, 100)"
              :disabled="row.available === 0" class="w-24 rounded-lg border border-gray-600 bg-gray-900 px-3 py-2 text-white disabled:opacity-50"
              @input="invalidateQuote" />
          </label>
        </div>
        <p v-if="!rows.length" class="text-sm text-gray-300">{{ t('tickets.booking.no_types') }}</p>
        <p v-if="selectionCount > 100" class="text-sm text-amber-200" role="alert">{{ t('tickets.booking.limit') }}</p>
        <button v-if="rows.length" type="submit" class="rounded-lg bg-indigo-600 px-4 py-2 font-semibold text-white hover:bg-indigo-500 disabled:opacity-50"
          :disabled="calculating || !selectionCount || selectionCount > 100">{{ t(calculating ? 'common.loading' : 'tickets.booking.calculate') }}</button>
      </form>
      <p v-if="quoteError" role="alert" class="text-sm text-amber-200">{{ t('tickets.booking.' + quoteError) }}</p>
      <div v-if="quote" aria-live="polite" class="space-y-3 rounded-xl border border-gray-600 bg-gray-900 p-4">
        <h4 class="font-semibold text-white">{{ t('tickets.booking.result') }}</h4>
        <div v-for="line in quote.lines" :key="line.ticketTypeId" class="flex flex-wrap justify-between gap-2 text-sm text-gray-200">
          <div class="min-w-0 break-words">
            <p>{{ line.quantity }} × {{ names.get(line.ticketTypeId) }}</p>
            <p v-if="line.discountedQuantity > 0" class="text-green-300">
              {{ t('tickets.booking.discount', { count: line.discountedQuantity, amount: money(line.discount, quote.currency) }) }}
              <template v-if="line.freeQuantity > 0"> · {{ t('tickets.booking.free', { count: line.freeQuantity }) }}</template>
            </p>
          </div>
          <span>{{ money(line.total, quote.currency) }}</span>
        </div>
        <p class="flex flex-wrap justify-between gap-2 border-t border-gray-700 pt-3 font-semibold text-white">
          <span>{{ t('tickets.booking.total') }}</span><span>{{ quote.totalText }} {{ quote.currency }}</span>
        </p>
      </div>
    </template>
  </section>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import api, { type ApiEnvelope } from '../../services/api';
import type { TicketType } from '../../store/tickets';
import { asApiError } from '../../utils/apiError';

interface Summary {
  groupName: string | null;
  role: 'adult' | 'child' | 'standard';
  maxAge: number | null;
  freeChildren: number;
  perAdult: boolean;
  includeLodging: boolean;
  startNight: string | null;
  endNightExclusive: string | null;
  poolName: string | null;
  poolKind: 'beds' | 'room' | null;
  basePrice: number;
  lodgingPrice: number;
  available: number;
}
interface Policy {
  currency: string;
  enabled: boolean;
  typeSummaries: Record<string, Summary>;
}
interface Quote {
  currency: string;
  totalText: string;
  lines: { ticketTypeId: string; quantity: number; total: number; discount: number; discountedQuantity: number; freeQuantity: number }[];
}
const props = defineProps<{ storeId: string; eventId: string }>();
const { t, locale } = useI18n();
const path = computed(() => '/stores/' + encodeURIComponent(props.storeId) + '/tickets/events/' + encodeURIComponent(props.eventId));
const policy = ref<Policy>();
const types = ref<TicketType[]>([]);
const counts = ref<Record<string, number | string>>({});
const names = computed(() => new Map(types.value.map(type => [type.id, type.name])));
const rows = computed(() => types.value.flatMap(type => {
  const summary = policy.value?.typeSummaries[type.id];
  return summary ? [{ ...summary, id: type.id, name: type.name }] : [];
}));
const warnings = computed(() => {
  const result: { key: string; group: string }[] = [];
  const groups = new Set(rows.value.filter(row => row.freeChildren > 0 && row.groupName).map(row => row.groupName!));
  for (const group of groups) {
    const assigned = rows.value.filter(row => row.groupName === group);
    if (!assigned.some(row => row.role === 'adult' && row.basePrice > 0)) result.push({ group, key: 'missing_adult' });
    if (!assigned.some(row => row.role === 'child')) result.push({ group, key: 'missing_child' });
  }
  return result;
});
const selection = computed(() => rows.value.flatMap(row => {
  const quantity = Number(counts.value[row.id]);
  return quantity > 0 ? [{ ticketTypeId: row.id, quantity }] : [];
}));
const selectionCount = computed(() => selection.value.reduce((sum, item) => sum + item.quantity, 0));
const loading = ref(false);
const calculating = ref(false);
const loadError = ref('');
const quoteError = ref('');
const quote = ref<Quote>();
let loadGeneration = 0;
let quoteGeneration = 0;
const config = { skipErrorFlash: true };

function money(amount: number, currency: string) {
  return new Intl.NumberFormat(locale.value, { maximumFractionDigits: 20 }).format(amount) + ' ' + currency;
}
function date(value: string) {
  return new Intl.DateTimeFormat(locale.value, { timeZone: 'UTC' }).format(new Date(value + 'T00:00:00Z'));
}
function invalidateQuote() {
  quoteGeneration++;
  calculating.value = false;
  quote.value = undefined;
  quoteError.value = '';
}
function errorKey(cause: unknown) {
  switch (asApiError(cause).response?.data?.code) {
    case 'booking_unsupported': return 'unsupported';
    case 'booking_event_not_found': return 'not_found';
    case 'booking_forbidden': return 'forbidden';
    case 'booking_unavailable': return 'unavailable';
    default: return 'load_error';
  }
}
async function load() {
  const generation = ++loadGeneration;
  const eventPath = path.value;
  loading.value = true;
  policy.value = undefined;
  types.value = [];
  counts.value = {};
  loadError.value = '';
  invalidateQuote();
  try {
    const { data } = await api.get<ApiEnvelope<Policy>>(eventPath + '/booking-policy', config);
    if (generation !== loadGeneration) return;
    if (data.data.enabled) {
      const response = await api.get<ApiEnvelope<TicketType[]>>(eventPath + '/ticket-types', config);
      if (generation !== loadGeneration) return;
      types.value = response.data.data;
      if (Object.keys(data.data.typeSummaries).some(id => !names.value.has(id))) {
        loadError.value = 'load_error';
        return;
      }
      counts.value = Object.fromEntries(types.value.map(type => [type.id, 0]));
    }
    policy.value = data.data;
  } catch (cause) {
    if (generation === loadGeneration) loadError.value = errorKey(cause);
  } finally {
    if (generation === loadGeneration) loading.value = false;
  }
}
async function calculate() {
  if (calculating.value || !selectionCount.value || selectionCount.value > 100) return;
  invalidateQuote();
  const generation = quoteGeneration;
  calculating.value = true;
  try {
    const response = await api.post<ApiEnvelope<Quote>>(path.value + '/booking-quote', { tickets: selection.value }, config);
    if (generation === quoteGeneration) quote.value = response.data.data;
  } catch (cause) {
    if (generation === quoteGeneration) quoteError.value = errorKey(cause);
  } finally {
    if (generation === quoteGeneration) calculating.value = false;
  }
}
watch(path, load, { immediate: true, flush: 'sync' });
onBeforeUnmount(() => { loadGeneration++; quoteGeneration++; });
</script>

<style scoped>
.booking-button {
  @apply rounded-lg border border-gray-600 px-3 py-2 text-sm font-medium text-indigo-300 hover:bg-gray-700 focus-visible:ring-2 focus-visible:ring-indigo-400;
}
</style>

<template>
  <TicketBookingPanel v-if="legacy" :store-id="storeId" :event-id="eventId" />
  <section v-else class="space-y-5 p-4 text-gray-200 sm:p-6">
    <h3 class="text-lg font-semibold text-white">{{ b('title') }}</h3>
    <p v-if="loading" role="status">{{ t('common.loading') }}</p>
    <div v-if="loadError" class="space-y-2">
      <p role="alert">{{ loadError }}</p>
      <button type="button" class="secondary" @click="reload">{{ t('common.retry') }}</button>
    </div>

    <template v-if="editor">
      <form ref="settingsForm" class="space-y-5" @submit.prevent>
        <fieldset :disabled="saving || loading" class="min-w-0 space-y-5">
          <label class="inline-flex items-center gap-3 font-semibold text-white">
            <input v-model="editor.enabled" type="checkbox" class="size-5" @change="offerOnEnable" />
            {{ e('enable') }}
          </label>
          <p v-if="!editor.enabled" class="help">{{ e(initiallyEnabled ? 'disable_warning' : 'off') }}</p>

          <template v-if="editor.enabled">
            <details class="section">
              <summary>{{ b('guide') }}</summary>
              <dl class="mt-4 space-y-3">
                <div v-for="kind in ['meetup', 'conference', 'stay']" :key="kind">
                  <dt class="font-semibold">{{ b(kind) }}</dt><dd class="help">{{ b(kind + '_help') }}</dd>
                </div>
              </dl>
            </details>
            <section class="space-y-3">
              <h4>{{ e('groups') }}</h4>
              <p class="help">{{ e('groups_help') }}</p>
              <fieldset v-for="(group, i) in editor.groups" :key="group.id" class="section">
                <legend>{{ group.name || e('group') }}</legend>
                <div class="fields">
                  <label>{{ e('group_name') }}<input v-model="group.name" required maxlength="128" /></label>
                  <label>{{ e('allowance') }}<input v-model.number="group.freeChildren" type="number" step="1" min="0" max="100" required /></label>
                  <label v-if="group.freeChildren > 0">{{ e('basis') }}
                    <select v-model="group.perAdult"><option :value="false">{{ e('per_order') }}</option><option :value="true">{{ e('per_adult') }}</option></select>
                  </label>
                </div>
                <p v-if="warnings.get(group.id)" class="warn" role="status">{{ warnings.get(group.id) }}</p>
                <details :open="Boolean(group.arrival || group.departure || usesLodging(group.id))" class="mt-3">
                  <summary>{{ e('stay_options') }}</summary>
                  <div class="fields">
                    <label>{{ e('arrival') }}<input v-model="group.arrival" type="date" :required="Boolean(group.departure) || usesLodging(group.id)" /></label>
                    <label>{{ e('departure') }}<input v-model="group.departure" type="date" :min="firstDeparture(group.arrival)" :required="Boolean(group.arrival) || usesLodging(group.id)" /></label>
                  </div>
                  <label v-if="group.freeChildren > 0" class="check"><input v-model="group.includeLodging" type="checkbox" />{{ e('include_lodging') }}</label>
                </details>
                <button type="button" class="action mt-4" @click="removeGroup(i)">{{ e('remove_group') }}</button>
              </fieldset>
              <button type="button" class="secondary" :disabled="editor.groups.length >= 64" @click="addGroup">{{ e('add_group') }}</button>
            </section>

            <details class="section" :open="editor.pools.length > 0">
              <summary>{{ e('rooms') }}</summary>
              <p class="help mt-2">{{ e('rooms_help') }}</p>
              <fieldset v-for="(pool, i) in editor.pools" :key="pool.id" class="section mt-4">
                <legend>{{ pool.name || e('pool') }}</legend>
                <div class="fields">
                  <label>{{ e('pool_name') }}<input v-model="pool.name" maxlength="128" required /></label>
                  <label>{{ e('pool_kind') }}<select v-model="pool.kind"><option value="beds">{{ b('beds') }}</option><option value="room">{{ b('room') }}</option></select></label>
                </div>
                <div v-for="(unit, j) in pool.units" :key="j" class="fields items-end">
                  <label>{{ e('room_code') }}<input v-model="unit.id" maxlength="128" pattern="[a-zA-Z0-9._\-]+" placeholder="A-101" required /></label>
                  <label>{{ e('beds') }}<input v-model.number="unit.capacity" type="number" min="1" max="1000" required /></label>
                  <button type="button" class="action" @click="pool.units.splice(j, 1)">{{ e('remove_room') }}</button>
                </div>
                <div class="mt-4 flex flex-wrap gap-3">
                  <button type="button" class="secondary" :disabled="pool.units.length >= 500" @click="pool.units.push({ id: '', capacity: 1 })">{{ e('add_room') }}</button>
                  <button type="button" class="action" @click="removePool(i)">{{ e('remove_pool') }}</button>
                </div>
              </fieldset>
              <button type="button" class="secondary mt-3" :disabled="editor.pools.length >= 64" @click="addPool">{{ e('add_pool') }}</button>
            </details>

            <section class="space-y-3">
              <h4>{{ e('assignments') }}</h4><p class="help">{{ e('assignments_help') }}</p>
              <p v-if="!editor.offers.length">{{ b('no_types') }}</p>
              <fieldset v-for="offer in editor.offers" :key="offer.ticketTypeId" class="section">
                <legend>{{ names.get(offer.ticketTypeId) }} · {{ prices.get(offer.ticketTypeId) }} {{ editor.currency }}
                  <span v-if="!activeTypes.has(offer.ticketTypeId)"> · {{ e('inactive') }}</span>
                </legend>
                <div class="fields">
                  <label>{{ e('group') }}
                    <select v-model="offer.groupId"><option :value="null">{{ b('ordinary') }}</option>
                      <option v-for="(group, i) in editor.groups" :key="group.id" :value="group.id">{{ group.name || e('group') + ' ' + (i + 1) }}</option>
                    </select>
                  </label>
                  <label v-if="offer.groupId">{{ e('role') }}
                    <select v-model="offer.role"><option v-for="role in ['standard', 'adult', 'child']" :key="role" :value="role">{{ b(role) }}</option></select>
                  </label>
                  <label v-if="offer.groupId && offer.role === 'child'">{{ e('age') }}
                    <input v-model.number="offer.maxAge" type="number" min="0" max="120" required />
                  </label>
                  <label v-if="offer.groupId && editor.pools.length">{{ e('pool') }}
                    <select v-model="offer.poolId"><option :value="null">{{ e('admission_only') }}</option>
                      <option v-for="(pool, i) in editor.pools" :key="pool.id" :value="pool.id">{{ pool.name || e('pool') + ' ' + (i + 1) }}</option>
                    </select>
                  </label>
                  <label v-if="offer.groupId && offer.poolId">{{ e('supplement') }} ({{ editor.currency }})
                    <input v-model="offer.lodgingPrice" type="text" inputmode="decimal" pattern="(?:1000000000(?:[.,]0{1,28})?|(?:0|[1-9][0-9]{0,8})(?:[.,][0-9]{1,28})?)" required />
                  </label>
                </div>
              </fieldset>
            </section>
          </template>
        </fieldset>

        <p v-if="error" role="alert" class="warn">{{ error }}</p>
        <p v-if="saved" role="status" class="text-green-300">{{ e('saved') }}</p>
        <div class="flex flex-wrap gap-3">
          <button type="button" class="primary" :disabled="!dirty || saving || loading || conflict" @click="save">{{ saving ? t('tickets.saving') : e('save') }}</button>
          <button type="button" class="secondary" :disabled="saving || loading" @click="reload">{{ dirty || conflict ? e('discard') : t('common.refresh') }}</button>
        </div>
      </form>

      <form class="section space-y-3" @submit.prevent="preview">
        <h4>{{ b('sample') }}</h4><p class="help">{{ e('sample_help') }}</p>
        <div class="fields">
          <label v-for="type in editor.ticketTypes.filter(type => type.active)" :key="type.id">{{ type.name }} · {{ type.price }} {{ editor.currency }}
            <input v-model.number="counts[type.id]" type="number" step="1" min="0" max="10" :aria-label="b('quantity') + ' · ' + type.name" />
          </label>
        </div>
        <p v-if="totalQty > 100" class="warn">{{ b('limit') }}</p>
        <button type="submit" class="secondary" :disabled="calculating || saving || loading || conflict || !totalQty || totalQty > 100">{{ calculating ? t('common.loading') : b('calculate') }}</button>
        <p v-if="previewError" role="alert" class="warn">{{ previewError }}</p>
        <TicketBookingQuote v-if="quote" :quote="quote" :names="names" />
      </form>
    </template>
  </section>
</template>

<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import api, { type ApiEnvelope } from '../../services/api';
import { asApiError } from '../../utils/apiError';
import TicketBookingPanel from './TicketBookingPanel.vue';
import TicketBookingQuote from './TicketBookingQuote.vue';
import { draftPayload, type BookingDraft, type BookingEditor, type BookingQuote } from './ticketBookingEditor';

const props = defineProps<{ storeId: string; eventId: string }>();
const emit = defineEmits<{ state: [dirty: boolean, saving: boolean] }>();
const { t } = useI18n();
const b = (key: string) => t('tickets.booking.' + key);
const e = (key: string) => t('tickets.booking.editor.' + key);
const path = computed(() => '/stores/' + encodeURIComponent(props.storeId) + '/tickets/events/' + encodeURIComponent(props.eventId) + '/booking-editor');
const config = { skipErrorFlash: true };
const editor = ref<BookingEditor>();
const baseline = ref<BookingDraft>();
const initiallyEnabled = ref(false);
const dirty = computed(() => !!editor.value && JSON.stringify(draftPayload(editor.value)) !== JSON.stringify(baseline.value));
const legacy = ref(false);
const loading = ref(false);
const saving = ref(false);
const saved = ref(false);
const conflict = ref(false);
const error = ref('');
const loadError = ref('');
const previewError = ref('');
const calculating = ref(false);
const quote = ref<BookingQuote>();
const counts = ref<Record<string, number | string>>({});
const settingsForm = ref<HTMLFormElement>();
const ticketTypes = computed(() => editor.value?.ticketTypes || []);
const names = computed(() => new Map(ticketTypes.value.map(type => [type.id, type.name])));
const prices = computed(() => new Map(ticketTypes.value.map(type => [type.id, type.price])));
const activeTypes = computed(() => new Set(ticketTypes.value.filter(type => type.active).map(type => type.id)));
const tickets = computed(() => ticketTypes.value.filter(type => type.active && Number(counts.value[type.id]) > 0)
  .map(type => ({ ticketTypeId: type.id, quantity: Number(counts.value[type.id]) })));
const totalQty = computed(() => tickets.value.reduce((sum, item) => sum + item.quantity, 0));
let context = 0;
let quoteRequest = 0;
const warnings = computed(() => {
  const result = new Map<string, string>();
  if (!editor.value?.enabled) return result;
  for (const group of editor.value.groups) {
    if (!group.freeChildren) continue;
    const offers = editor.value.offers.filter(o => o.groupId === group.id && activeTypes.value.has(o.ticketTypeId));
    const messages = [];
    if (!offers.some(o => o.role === 'adult' && Number(prices.value.get(o.ticketTypeId)) > 0)) messages.push(e('need_adult'));
    if (!offers.some(o => o.role === 'child' && typeof o.maxAge === 'number')) messages.push(e('need_child'));
    if (messages.length) result.set(group.id, messages.join(' '));
  }
  return result;
});

function firstDeparture(arrival: string | null) {
  if (!arrival) return undefined;
  const day = new Date(arrival + 'T00:00:00Z');
  if (Number.isNaN(day.getTime())) return undefined;
  day.setUTCDate(day.getUTCDate() + 1);
  return day.toISOString().slice(0, 10);
}
function usesLodging(groupId: string) {
  return editor.value?.offers.some(o => o.groupId === groupId && o.poolId);
}
function offerOnEnable() {
  if (editor.value?.enabled && !editor.value.groups.length) addGroup();
}
function addGroup() {
  editor.value?.groups.push({ id: crypto.randomUUID(), name: '', arrival: null, departure: null, freeChildren: 0, perAdult: false, includeLodging: false });
}
function removeGroup(i: number) {
  if (!editor.value) return;
  const [removed] = editor.value.groups.splice(i, 1);
  editor.value.offers.forEach(offer => {
    if (offer.groupId === removed.id) {
      Object.assign(offer, { groupId: null, poolId: null, role: 'standard', maxAge: null, lodgingPrice: '0' });
    }
  });
}
function addPool() {
  editor.value?.pools.push({ id: crypto.randomUUID(), name: '', kind: 'beds', units: [{ id: '', capacity: 1 }] });
}
function removePool(i: number) {
  if (!editor.value) return;
  const [removed] = editor.value.pools.splice(i, 1);
  editor.value.offers.forEach(offer => {
    if (offer.poolId === removed.id) Object.assign(offer, { poolId: null, lodgingPrice: '0' });
  });
}

function invalidateQuote() {
  quoteRequest++;
  quote.value = undefined;
  previewError.value = '';
  calculating.value = false;
}
function accept(response: BookingEditor) {
  baseline.value = draftPayload(response);
  initiallyEnabled.value = response.enabled;
  editor.value = response;
  conflict.value = false;
  error.value = '';
  loadError.value = '';
}
function message(cause: unknown) {
  const code = asApiError(cause).response?.data?.code;
  switch (code) {
    case 'booking_event_not_found': return b('not_found');
    case 'booking_forbidden': return b('forbidden');
    case 'booking_conflict':
      conflict.value = true;
      error.value = e('conflict');
      return error.value;
    case 'booking_pending': case 'booking_legacy_sales': case 'booking_mapping_in_use':
    case 'booking_inventory_in_use': case 'preview_quantities': case 'preview_capacity':
    case 'preview_inactive': case 'booking_unavailable': case 'booking_search_limit':
    case 'booking_invalid': return e(code);
    default: return b('load_error');
  }
}
function reload() {
  if (loading.value || saving.value) return;
  if (dirty.value && !window.confirm(e('leave'))) return;
  void load();
}
async function load() {
  const generation = ++context;
  loading.value = true;
  saved.value = false;
  loadError.value = '';
  invalidateQuote();
  try {
    const { data } = await api.get<ApiEnvelope<BookingEditor>>(path.value, config);
    if (generation !== context) return;
    accept(data.data);
    counts.value = Object.fromEntries(data.data.ticketTypes.map(type => [type.id, 0]));
  } catch (cause) {
    if (generation !== context) return;
    if (!editor.value && asApiError(cause).response?.data?.code === 'booking_unsupported') legacy.value = true;
    else loadError.value = message(cause);
  } finally { if (generation === context) loading.value = false; }
}
function validDraft() {
  if (!settingsForm.value?.reportValidity() || !editor.value) return false;
  if (editor.value.enabled && (!editor.value.offers.some(o => o.groupId)
      || editor.value.pools.some(p => !p.units.length))) {
    error.value = e('booking_invalid');
    return false;
  }
  return true;
}
function submittedDraft(current: BookingEditor) {
  return current.enabled || !baseline.value ? draftPayload(current) : { ...baseline.value, enabled: false };
}
async function save() {
  if (!editor.value || !dirty.value || conflict.value || saving.value || loading.value || !validDraft()) return;
  if (initiallyEnabled.value && !editor.value.enabled && !window.confirm(e('disable_warning'))) return;
  const generation = context;
  saving.value = true;
  error.value = '';
  saved.value = false;
  invalidateQuote();
  try {
    const { data } = await api.put<ApiEnvelope<BookingEditor>>(path.value, submittedDraft(editor.value), config);
    if (generation !== context) return;
    accept(data.data);
    saved.value = true;
  } catch (cause) { if (generation === context) error.value = message(cause); }
  finally { if (generation === context) saving.value = false; }
}
async function preview() {
  if (!editor.value || loading.value || saving.value || conflict.value || calculating.value || !totalQty.value || totalQty.value > 100 || !validDraft()) return;
  const generation = ++quoteRequest;
  calculating.value = true;
  previewError.value = '';
  quote.value = undefined;
  try {
    const { data } = await api.post<ApiEnvelope<BookingQuote>>(path.value + '/preview',
      { ...submittedDraft(editor.value), tickets: tickets.value }, config);
    if (generation === quoteRequest) quote.value = data.data;
  } catch (cause) {
    if (generation === quoteRequest) {
      const text = message(cause);
      if (!conflict.value) previewError.value = text;
    }
  }
  finally { if (generation === quoteRequest) calculating.value = false; }
}
watch(editor, () => {
  invalidateQuote();
  saved.value = false;
  if (!conflict.value) error.value = '';
}, { deep: true, flush: 'sync' });
watch(counts, invalidateQuote, { deep: true, flush: 'sync' });
watch([dirty, saving], ([d, s]) => emit('state', d, s), { flush: 'sync' });
watch(path, () => {
  editor.value = undefined; saving.value = false; conflict.value = false; legacy.value = false;
  void load();
}, { immediate: true, flush: 'sync' });
onBeforeUnmount(() => { context++; quoteRequest++; emit('state', false, false); });
</script>

<style scoped>
.section { @apply min-w-0 rounded-xl border border-gray-700 p-3 sm:p-4; }
h4, legend { @apply font-semibold text-white; }
legend { @apply max-w-full break-words px-1; }
summary { @apply cursor-pointer font-medium text-indigo-300; }
.fields { @apply mt-2 grid min-w-0 gap-3 sm:grid-cols-2 lg:grid-cols-3; }
.fields label { @apply flex min-w-0 flex-col gap-1 text-sm; }
.fields input, .fields select { @apply w-full min-w-0 rounded-lg border border-gray-600 bg-gray-900 px-3 py-2 text-white; }
.check { @apply mt-3 flex items-center gap-2 text-sm; }
.help { @apply text-sm text-gray-300; }
.warn { @apply mt-2 text-sm text-amber-200; }
.primary, .secondary, .action { @apply rounded-lg px-3 py-2 text-sm font-medium disabled:opacity-50 focus-visible:ring-2 focus-visible:ring-indigo-400; }
.primary { @apply bg-indigo-600 text-white hover:bg-indigo-500; }
.secondary { @apply border border-gray-600 text-indigo-300 hover:bg-gray-700; }
.action { @apply justify-self-start text-indigo-300 hover:bg-gray-700; }
</style>

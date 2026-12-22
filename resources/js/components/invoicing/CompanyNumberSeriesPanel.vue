<template>
  <section class="invoicing-card-pad">
    <CompanyAppTabsNav :company-id="companyId" active-tab="series" />

    <div v-if="loading" class="text-sm text-gray-500 py-6">{{ t('common.loading') }}</div>

    <div v-else class="space-y-4">
      <div class="overflow-x-auto border border-gray-200 rounded-lg">
        <table class="w-full min-w-[800px] text-sm text-left">
          <thead class="bg-gray-50 text-gray-600 text-xs uppercase tracking-wide">
            <tr>
              <th class="px-4 py-3">{{ t('invoicing.series_col_name') }}</th>
              <th class="px-4 py-3">{{ t('invoicing.series_col_type') }}</th>
              <th class="px-4 py-3">{{ t('invoicing.series_col_format') }}</th>
              <th class="px-4 py-3">{{ t('invoicing.series_col_next') }}</th>
              <th class="px-4 py-3">{{ t('invoicing.series_col_period') }}</th>
              <th class="px-4 py-3 w-16">{{ t('invoicing.series_col_id') }}</th>
              <th class="px-4 py-3 w-24"></th>
            </tr>
          </thead>
          <tbody>
            <tr
              v-for="row in series"
              :key="String(row.id)"
              class="border-t border-gray-100 hover:bg-indigo-50/40"
            >
              <td class="px-4 py-3 font-medium text-gray-900">
                {{ row.name }}
                <span v-if="row.is_default" class="ml-1 text-xs text-indigo-600">★</span>
                <span
                  v-if="row.purpose === 'bitcoin'"
                  class="ml-1 inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900"
                >
                  {{ t('invoicing.series_bitcoin_badge') }}
                </span>
              </td>
              <td class="px-4 py-3 text-gray-600">{{ documentTypeLabel(row.document_type) }}</td>
              <td class="px-4 py-3 font-mono text-xs text-gray-700">{{ row.format }}</td>
              <td class="px-4 py-3 font-mono text-gray-900">{{ row.next_number_preview }}</td>
              <td class="px-4 py-3 text-gray-600">{{ periodLabel(row.reset_period) }}</td>
              <td class="px-4 py-3 text-gray-400 text-xs">{{ row.id }}</td>
              <td class="px-4 py-3">
                <div class="flex gap-1">
                  <button
                    type="button"
                    class="row-action-btn"
                    :title="t('common.edit')"
                    @click="openEdit(row)"
                  >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                    </svg>
                  </button>
                  <button
                    type="button"
                    class="row-action-btn row-action-btn--danger"
                    :title="t('common.delete')"
                    @click="remove(row)"
                  >
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                      <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                    </svg>
                  </button>
                </div>
              </td>
            </tr>
            <tr v-if="!series.length">
              <td colspan="7" class="px-4 py-8 text-center text-gray-500">
                {{ t('invoicing.series_empty') }}
              </td>
            </tr>
          </tbody>
        </table>
      </div>

      <button type="button" class="invoicing-link text-sm font-medium" @click="openCreate">
        + {{ t('invoicing.series_add') }}
      </button>

      <!-- One click instead of composing two series by hand: creates the
           Bitcoin series for invoices and credit notes with safe formats. -->
      <div
        v-if="localFirst && bitcoinSeriesMissing"
        class="rounded-lg border border-amber-200 bg-amber-50/60 p-4 space-y-2"
        data-testid="bitcoin-series-enable"
      >
        <h3 class="text-sm font-semibold text-gray-900">{{ t('invoicing.series_bitcoin_enable_title') }}</h3>
        <p class="text-sm text-gray-700">{{ t('invoicing.series_bitcoin_enable_text') }}</p>
        <p class="text-xs text-gray-600">{{ t('invoicing.series_bitcoin_responsibility') }}</p>
        <p v-if="!hasLinkedStore" class="text-xs text-amber-800">{{ t('invoicing.series_bitcoin_requires_store') }}</p>
        <button
          type="button"
          class="invoicing-btn-secondary text-sm"
          :disabled="!hasLinkedStore || saving"
          @click="enableBitcoin"
        >
          {{ t('invoicing.series_bitcoin_enable_action') }}
        </button>
      </div>

      <p v-if="saveError" class="text-sm text-red-600">{{ saveError }}</p>
    </div>

    <div
      v-if="modalOpen"
      class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/40"
      @click.self="closeModal"
    >
      <form class="bg-white rounded-xl shadow-xl w-full max-w-md p-5 space-y-4" @submit.prevent="saveModal">
        <div class="flex items-center justify-between">
          <h3 class="text-lg font-semibold text-gray-900">
            {{ editingId ? t('invoicing.series_edit_title') : t('invoicing.series_add_title') }}
          </h3>
          <button type="button" class="text-gray-400 hover:text-gray-700 text-xl" @click="closeModal">×</button>
        </div>

        <div>
          <label class="invoicing-sf-label">{{ t('invoicing.series_field_name') }}</label>
          <input v-model="form.name" type="text" required class="invoicing-sf-input" />
        </div>

        <div>
          <label class="invoicing-sf-label">{{ t('invoicing.series_field_type') }} *</label>
          <select
            v-model="form.document_type"
            class="invoicing-sf-input"
            required
            :disabled="Boolean(editingId) && form.purpose === 'bitcoin'"
          >
            <option v-for="opt in documentTypeOptions" :key="opt.value" :value="opt.value">
              {{ t(opt.labelKey) }}
            </option>
          </select>
        </div>

        <div>
          <label class="invoicing-sf-label">{{ t('invoicing.series_field_format') }} *</label>
          <select v-model="form.format" class="invoicing-sf-input mb-2">
            <option v-for="preset in FORMAT_PRESETS" :key="preset" :value="preset">{{ preset }}</option>
          </select>
          <input v-model="form.format" type="text" class="invoicing-sf-input font-mono text-sm uppercase" required />
          <p class="text-xs text-gray-500 mt-1">{{ t('invoicing.series_format_hint') }}</p>
        </div>

        <div>
          <label class="invoicing-sf-label">{{ t('invoicing.series_field_period') }} *</label>
          <select v-model="form.reset_period" class="invoicing-sf-input" required>
            <option value="yearly">{{ t('invoicing.series_period_yearly') }}</option>
            <option value="monthly">{{ t('invoicing.series_period_monthly') }}</option>
            <option value="never">{{ t('invoicing.series_period_never') }}</option>
          </select>
        </div>

        <div>
          <label class="invoicing-sf-label">{{ t('invoicing.series_field_next') }}</label>
          <input v-model.number="form.last_number" type="number" min="0" class="invoicing-sf-input" />
          <p class="text-xs text-gray-600 mt-1">
            {{ t('invoicing.series_next_preview') }}: <strong class="font-mono">{{ nextPreview }}</strong>
          </p>
        </div>

        <label class="flex items-center gap-2 text-sm text-gray-700">
          <input
            v-model="form.is_default"
            type="checkbox"
            class="rounded border-gray-300"
            :disabled="form.purpose === 'bitcoin'"
          />
          {{ t('invoicing.series_field_default') }}
        </label>

        <div v-if="showBitcoinField" class="space-y-1" data-testid="series-bitcoin-field">
          <label class="flex items-center gap-2 text-sm text-gray-700">
            <input
              type="checkbox"
              class="rounded border-gray-300"
              :checked="form.purpose === 'bitcoin'"
              :disabled="bitcoinFieldDisabled"
              @change="onBitcoinPurposeToggle"
            />
            {{ t('invoicing.series_field_bitcoin') }}
          </label>
          <p class="text-xs text-gray-500">{{ t('invoicing.series_field_bitcoin_hint') }}</p>
          <p v-if="bitcoinFieldLocked" class="text-xs text-gray-600" data-testid="series-bitcoin-locked">
            {{ t('invoicing.series_error_purpose_locked') }}
          </p>
          <p v-if="form.purpose === 'bitcoin'" class="text-xs text-gray-600">
            {{ t('invoicing.series_bitcoin_responsibility') }}
          </p>
          <p v-if="!hasLinkedStore && form.purpose !== 'bitcoin'" class="text-xs text-amber-800">
            {{ t('invoicing.series_bitcoin_requires_store') }}
          </p>
        </div>

        <p v-if="modalError" class="text-sm text-red-600">{{ modalError }}</p>

        <div class="flex justify-center pt-2">
          <button type="submit" class="invoicing-btn-primary px-10" :disabled="saving">
            {{ t('invoicing.series_confirm') }}
          </button>
        </div>
      </form>
    </div>
  </section>
</template>

<script setup lang="ts">
import { asApiError } from "../../utils/apiError";
import { toAppRows } from "../../evolu/queryLoad";
import { computed, onMounted, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useQuery } from '@evolu/vue';
import { invoicingApi } from '../../services/api';
import { useInvoicingSaveFeedback } from '../../composables/useInvoicingSaveFeedback';
import CompanyAppTabsNav from './CompanyAppTabsNav.vue';
import {
  DOCUMENT_TYPE_OPTIONS,
  FORMAT_PRESETS,
  emptySeriesForm,
  seriesToForm,
  type NumberSeriesRow,
} from '../../composables/useCompanyNumberSeries';
import {
  allCompaniesDetailQuery,
  allDocumentsQuery,
  allNumberSeriesQuery,
  useInvoicingEvolu,
} from '../../evolu/client';
import type { EvoluDocumentRow } from '../../evolu/documentMap';
import { isInvoicingLocalFirst } from '../../evolu/flags';
import {
  BITCOIN_SERIES_DOCUMENT_TYPES,
  createNumberSeries,
  deleteNumberSeries,
  enableBitcoinSeries,
  resolveBitcoinSeries,
  seedDefaultNumberSeries,
  localizedDefaultSeries,
  updateNumberSeries,
  type NumberSeriesGuardContext,
} from '../../evolu/numberSeriesCrud';
import { previewNextNumber } from '../../evolu/numberSeriesFormat';
import {
  evoluNumberSeriesToApi,
  type EvoluNumberSeriesRow,
} from '../../evolu/numberSeriesMap';
import type { CompanyId, DocumentType, NumberSeriesId } from '../../evolu/schema';

const props = defineProps<{ companyId: string }>();

const { t } = useI18n();
const { notifySaved } = useInvoicingSaveFeedback();
const localFirst = isInvoicingLocalFirst();
const evolu = localFirst ? useInvoicingEvolu() : null;
const seriesRows = localFirst ? useQuery(allNumberSeriesQuery) : ref([]);
const companyRows = localFirst ? useQuery(allCompaniesDetailQuery) : ref([]);
const documentRows = localFirst ? useQuery(allDocumentsQuery) : ref([]);

const series = ref<NumberSeriesRow[]>([]);
const loading = ref(true);
const saving = ref(false);
const saveError = ref('');
const modalOpen = ref(false);
const editingId = ref<number | string | null>(null);
const modalError = ref('');
const form = reactive(emptySeriesForm());

/** A Bitcoin series needs the store that takes the Bitcoin payment. */
const hasLinkedStore = computed(() => {
  const company = (companyRows.value as ReadonlyArray<{ id: unknown; linkedStoreId?: string | null }>)
    .find((row) => row.id === props.companyId);
  return Boolean(company?.linkedStoreId?.trim());
});

const bitcoinSeriesMissing = computed(() => {
  const rows = localSeriesRows();
  return BITCOIN_SERIES_DOCUMENT_TYPES.some(
    (type) => !resolveBitcoinSeries(rows, props.companyId as CompanyId, type),
  );
});

const showBitcoinField = computed(() =>
  localFirst
  && (form.purpose === 'bitcoin' || BITCOIN_SERIES_DOCUMENT_TYPES.includes(form.document_type as DocumentType)),
);

/** Set when the series is created; an existing series keeps what it is. */
const bitcoinFieldLocked = computed(() => localFirst && Boolean(editingId.value));

/** Switching it ON needs a store; an existing Bitcoin series can always be read. */
const bitcoinFieldDisabled = computed(
  () => bitcoinFieldLocked.value || (form.purpose !== 'bitcoin' && !hasLinkedStore.value),
);

function onBitcoinPurposeToggle(event: Event) {
  const checked = (event.target as HTMLInputElement).checked;
  form.purpose = checked ? 'bitcoin' : null;
  if (checked) form.is_default = false;
}

function guardContext(): NumberSeriesGuardContext {
  return { hasLinkedStore: hasLinkedStore.value };
}

const SERIES_ERROR_CODES = new Set([
  'format_missing_counter',
  'format_collision',
  'bitcoin_series_type',
  'bitcoin_series_default',
  'bitcoin_series_exists',
  'bitcoin_series_requires_store',
  'purpose_locked',
  'series_in_use',
  'only_series_for_type',
]);

function seriesErrorMessage(error: unknown): string {
  return typeof error === 'string' && SERIES_ERROR_CODES.has(error)
    ? t(`invoicing.series_error_${error}`)
    : t('common.error_generic');
}

const documentTypeOptions = computed(() =>
  localFirst
    ? DOCUMENT_TYPE_OPTIONS.filter((opt) => opt.value !== 'order_issued')
    : DOCUMENT_TYPE_OPTIONS,
);

const nextPreview = computed(() => {
  const counter = Math.max(0, Number(form.last_number) || 0) + 1;
  return previewNextNumber(
    {
      format: form.format,
      resetPeriod: form.reset_period,
      periodKey: null,
      lastNumber: String(Math.max(0, Number(form.last_number) || 0)),
    },
    counter,
  );
});

function documentTypeLabel(type: string) {
  const opt = DOCUMENT_TYPE_OPTIONS.find((o) => o.value === type);
  return opt ? t(opt.labelKey) : type;
}

function periodLabel(period: string) {
  if (period === 'monthly') return t('invoicing.series_period_monthly');
  if (period === 'never') return t('invoicing.series_period_never');
  return t('invoicing.series_period_yearly');
}

function localSeriesRows(): EvoluNumberSeriesRow[] {
  return toAppRows<EvoluNumberSeriesRow>(seriesRows.value).filter(
    (row) => row.companyId === props.companyId,
  );
}

function syncLocalSeriesList() {
  series.value = localSeriesRows()
    .map(evoluNumberSeriesToApi)
    .sort((a, b) => {
      const typeCmp = a.document_type.localeCompare(b.document_type);
      if (typeCmp !== 0) return typeCmp;
      if (a.is_default !== b.is_default) return a.is_default ? -1 : 1;
      return a.name.localeCompare(b.name, 'sk');
    });
}

async function loadLocal() {
  if (!evolu) return;
  loading.value = true;
  saveError.value = '';
  try {
    await evolu.loadQuery(allNumberSeriesQuery);
    if (localSeriesRows().length === 0) {
      seedDefaultNumberSeries(
        evolu,
        props.companyId as CompanyId,
        toAppRows<EvoluNumberSeriesRow>(seriesRows.value),
        localizedDefaultSeries(t),
      );
      await evolu.loadQuery(allNumberSeriesQuery);
    }
    syncLocalSeriesList();
  } finally {
    loading.value = false;
  }
}

async function loadServer() {
  loading.value = true;
  saveError.value = '';
  try {
    series.value = await invoicingApi.numberSeries.list(props.companyId);
  } catch (rawError) {
    const e = asApiError(rawError);
    saveError.value = e?.response?.data?.message ?? t('common.error_generic');
  } finally {
    loading.value = false;
  }
}

async function load() {
  if (localFirst) await loadLocal();
  else await loadServer();
}

// One number per opened modal: a save that finishes after the modal was
// closed or reopened for another series must not close or mark the new one.
let modalSession = 0;

function openCreate() {
  modalSession++;
  editingId.value = null;
  modalError.value = '';
  Object.assign(form, emptySeriesForm());
  modalOpen.value = true;
}

function openEdit(row: NumberSeriesRow) {
  modalSession++;
  editingId.value = row.id;
  modalError.value = '';
  Object.assign(form, seriesToForm(row));
  modalOpen.value = true;
}

async function enableBitcoin() {
  if (!evolu) return;
  saving.value = true;
  saveError.value = '';
  try {
    await Promise.all([evolu.loadQuery(allNumberSeriesQuery), evolu.loadQuery(allCompaniesDetailQuery)]);
    const result = enableBitcoinSeries(
      evolu,
      props.companyId as CompanyId,
      toAppRows<EvoluNumberSeriesRow>(seriesRows.value),
      guardContext(),
      t,
    );
    await loadLocal();
    if (result.skipped.length > 0) {
      saveError.value = seriesErrorMessage(result.skipped[0].error);
    } else if (result.created.length > 0) {
      notifySaved('invoicing.series_bitcoin_enabled');
    }
  } finally {
    saving.value = false;
  }
}

function closeModal() {
  modalSession++;
  modalOpen.value = false;
  editingId.value = null;
}

async function saveModalLocal() {
  if (!evolu) return;
  saving.value = true;
  saveError.value = '';
  modalError.value = '';
  const payload = { ...form, format: form.format.toUpperCase() };
  // Fixed before the await: the modal could be reopened for another series.
  const targetId = editingId.value;
  const session = modalSession;
  // The save itself goes on for the series it was started for; only its
  // result must not land in another modal - there it is shown on the panel.
  const sameModal = () => session === modalSession;
  const fail = (message: string) => {
    if (sameModal()) modalError.value = message;
    else saveError.value = message;
  };
  try {
    await evolu.loadQuery(allDocumentsQuery);
    const rows = localSeriesRows();
    if (targetId) {
      const existing = rows.find((row) => row.id === targetId);
      if (!existing) {
        fail(t('common.error_generic'));
        return;
      }
      const result = updateNumberSeries(
        evolu,
        targetId as NumberSeriesId,
        props.companyId as CompanyId,
        rows,
        payload,
        existing,
        guardContext(),
      );
      if (!result.ok) {
        fail(seriesErrorMessage(result.error));
        return;
      }
    } else {
      const result = createNumberSeries(
        evolu,
        props.companyId as CompanyId,
        rows,
        payload,
        guardContext(),
      );
      if (!result.ok) {
        fail(seriesErrorMessage(result.error));
        return;
      }
    }
    if (sameModal()) closeModal();
    await loadLocal();
    notifySaved('invoicing.series_saved');
  } finally {
    saving.value = false;
  }
}

async function saveModalServer() {
  saving.value = true;
  saveError.value = '';
  const payload = { ...form, format: form.format.toUpperCase() };
  try {
    if (editingId.value) {
      await invoicingApi.numberSeries.update(props.companyId, String(editingId.value), payload);
    } else {
      await invoicingApi.numberSeries.create(props.companyId, payload);
    }
    closeModal();
    await loadServer();
    notifySaved('invoicing.series_saved');
  } catch (rawError) {
    const e = asApiError(rawError);
    saveError.value = e?.response?.data?.message ?? t('common.error_generic');
  } finally {
    saving.value = false;
  }
}

async function saveModal() {
  if (localFirst) await saveModalLocal();
  else await saveModalServer();
}

async function removeLocal(row: NumberSeriesRow) {
  if (!evolu) return;
  await evolu.loadQuery(allDocumentsQuery);
  const result = deleteNumberSeries(
    evolu,
    row.id as NumberSeriesId,
    props.companyId as CompanyId,
    localSeriesRows(),
    toAppRows<EvoluDocumentRow>(documentRows.value),
  );
  if (!result.ok) {
    saveError.value = seriesErrorMessage(result.error);
    return;
  }
  await loadLocal();
  notifySaved('invoicing.series_saved');
}

async function removeServer(row: NumberSeriesRow) {
  try {
    await invoicingApi.numberSeries.delete(props.companyId, String(row.id));
    await loadServer();
    notifySaved('invoicing.series_saved');
  } catch (rawError) {
    const e = asApiError(rawError);
    saveError.value = e?.response?.data?.message ?? t('common.error_generic');
  }
}

async function remove(row: NumberSeriesRow) {
  if (!window.confirm(t('invoicing.series_confirm_delete', { name: row.name }))) return;
  if (localFirst) await removeLocal(row);
  else await removeServer(row);
}

if (localFirst) {
  watch(seriesRows, syncLocalSeriesList, { deep: true });
}

onMounted(load);
</script>

<style scoped>
.row-action-btn {
  @apply p-2 text-black/90 hover:text-white hover:bg-indigo-500/80 rounded transition-colors inline-flex items-center justify-center;
}

.row-action-btn--danger {
  @apply hover:bg-red-500/80;
}
</style>

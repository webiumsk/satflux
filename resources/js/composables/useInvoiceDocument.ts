import { asApiError } from '../utils/apiError';
import { computed, onUnmounted, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';
import type { InvoiceLineForm } from '../components/invoicing/InvoiceLivePreview.vue';
import type { OwnerId } from '@evolu/common/local-first';
import { invoicingApi } from '../services/api';
import { isInvoicingLocalFirst } from '../evolu/flags';
import { deFullInvoiceBuyerMissing } from '../evolu/deInvoiceRules';
import { defaultPdfLocaleForJurisdiction } from '../config/jurisdictionRules';
import { allDocumentEventsQuery, allDocumentSnapshotsQuery, allDocumentsQuery } from '../evolu/client';
import { scopedEvolu } from '../evolu/ownerScope';
import {
  latestSnapshotRowForDocument,
  parseIssuedSnapshotRow,
  type EvoluDocumentSnapshotRow,
  type IssuedDocumentSnapshotV1,
} from '../evolu/documentSnapshotCrud';
import type { CompanyId, DocumentId, DocumentLineId } from '../evolu/schema';
import type { DocumentSavePayload } from '../evolu/documentCrud';
import { calcDocumentTotals, payloadFromApiDocument, markLocalDocumentPaid } from '../evolu/documentCrud';
import { hasHistoricalSignedSource, isSignedInvoiceLine, signedLineAmounts } from '../evolu/signedInvoiceLines';
import { localIsoDate } from '../evolu/numberSeriesFormat';
import { resolveLocalEmailSettingsForBridge } from '../evolu/companySettingsCrud';
import { documentVariableSymbol } from '../evolu/documentNumber';
import { documentHistoryFromEvents, type DocumentHistoryEntry } from '../evolu/documentEventLog';
import { resolveInvoicePreviewContact } from './invoicePreviewContact';
import type { EvoluDocumentRow } from '../evolu/documentMap';
import type { EvoluNumberSeriesRow } from '../evolu/numberSeriesMap';
import { BITCOIN_SERIES_PURPOSE, resolveDocumentSeriesProfile } from '../evolu/documentSeriesProfile';
import { hidesSeriesExcludedDocuments, isSeriesExcludedDocument } from '../evolu/seriesDocumentVisibility';
import type { InvoicingCompanyRecord } from '../evolu/companyMap';
import type { CompanyContactRow } from './useCompanyContact';
import {
  buildEphemeralSnapshot,
  fetchEphemeralBtcpayCheckout,
  fetchExistingEphemeralBtcpayCheckout,
  fetchEphemeralPaymentLinkStatus,
  resolveEphemeralBridgeCompanyId,
  type EphemeralPaymentLink,
} from '../evolu/ephemeralBridge';
import { useLocalInvoiceDocumentSupport } from './useLocalInvoiceDocument';
import { useStoresStore } from '../store/stores';
import { useAuthStore } from '../store/auth';
import { canReconcilePaymentIntentOwner, paymentIntentMatchesOutstanding } from '../evolu/paymentIntentSync';
import { appSettingsFromCompany } from './useCompanyAppSettings';
import { useCompanyVatPolicy } from './useCompanyVatPolicy';
import { DEFAULT_INVOICE_LINE_UNIT } from './useInvoiceLineUnits';
import { invoicingDocumentRoutes, type InvoicingDocumentRoutes } from './useInvoicingDocumentRoutes';
import type { InvoicingDocumentKind } from './useInvoicingLayout';
import { defaultWarehouseId, type WarehouseRow } from './useCompanyWarehouse';
import { toAppRows } from "../evolu/queryLoad";
import { withTimeout } from '../evolu/asyncTimeout';

function parseDocumentAmountPaid(value: unknown): number | null {
  if (value == null || value === '') {
    return null;
  }
  const amount = typeof value === 'number' ? value : parseFloat(String(value));
  return Number.isFinite(amount) ? amount : null;
}

export type InvoicingFormDocumentType =
  | 'invoice'
  | 'proforma'
  | 'quote'
  | 'credit_note'
  | 'delivery_note'
  | 'order_received';

const NEW_DOCUMENT_ROUTE_NAMES = new Set([
  'invoicing-invoice-new',
  'invoicing-proforma-new',
  'invoicing-quote-new',
  'invoicing-credit-note-new',
  'invoicing-delivery-note-new',
  'invoicing-order-new',
]);

export function useInvoiceDocument() {
  const { t, locale } = useI18n();
  const route = useRoute();
  const router = useRouter();
  const localFirst = isInvoicingLocalFirst();
  const local = localFirst ? useLocalInvoiceDocumentSupport() : null;
  const storesStore = useStoresStore();
  const auth = useAuthStore();

  const companyId = computed(() => route.params.companyId as string);
  const documentId = computed(() => route.params.documentId as string | undefined);

  const saving = ref(false);
  const error = ref('');
  const success = ref('');
  const documentStatus = ref('draft');
  const editorReady = ref(false);
  const editorRevision = ref(0);
  const canDelete = ref(false);
  const canCancel = ref(false);
  const canUnmarkPaid = ref(false);
  const documentNumber = ref('');
  const nextNumberPreview = ref('');
  const paidAt = ref<string | null>(null);
  const paidPaymentMethod = ref<string | null>(null);
  const serverBuyerSnapshot = ref<Record<string, unknown> | null>(null);
  const amountPaid = ref<number | null>(null);
  const bankMatch = ref<{
    match_type?: string;
    matched_at?: string;
    transaction?: { booked_at?: string };
  } | null>(null);
  const company = ref<InvoicingCompanyRecord | null>(null);
  const contacts = ref<CompanyContactRow[]>([]);
  const warehouses = ref<WarehouseRow[]>([]);
  const linkedStores = ref<InvoicingCompanyRecord['stores']>([]);
  const history = ref<DocumentHistoryEntry[]>([]);
  const neighborIds = ref<string[]>([]);
  const tagsInput = ref('');
  const paymentToken = ref<string | null>(null);
  const localBtcpayCheckoutLink = ref('');
  const localBtcpayCheckoutLoading = ref(false);
  const localBtcpayInvoiceId = ref('');
  const localBtcpayIntent = ref<EphemeralPaymentLink | null>(null);
  let localBtcpayGeneration = 0;
  let disposed = false;
  let localBtcpaySyncing = false;
  let localBtcpayPollTimer: ReturnType<typeof setInterval> | null = null;
  const sourceDocument = ref<{ id: string; number?: string; type?: string } | null>(null);
  const finalInvoice = ref<{ id: string; number?: string; status?: string } | null>(null);
  const quoteStatus = ref<string | null>(null);
  const resolvedQuoteStatus = ref<string | null>(null);

  const documentKind = computed(
    () => (route.meta.documentKind as InvoicingDocumentKind | undefined) ?? 'invoice'
  );

  function resolveDocumentTypeFromRoute(): InvoicingFormDocumentType {
    if (documentKind.value === 'proforma') return 'proforma';
    if (documentKind.value === 'quote') return 'quote';
    if (documentKind.value === 'credit_note') return 'credit_note';
    if (documentKind.value === 'delivery_note') return 'delivery_note';
    if (documentKind.value === 'order_received') return 'order_received';
    return 'invoice';
  }

  const documentType = ref<InvoicingFormDocumentType>(
    resolveDocumentTypeFromRoute()
  );

  const documentRoutes = computed<InvoicingDocumentRoutes>(() =>
    invoicingDocumentRoutes(documentType.value)
  );

  const isProforma = computed(() => documentType.value === 'proforma');
  const isQuote = computed(() => documentType.value === 'quote');
  const isCreditNote = computed(() => documentType.value === 'credit_note');

  watch(
    () => route.meta.documentKind,
    async () => {
      documentType.value = resolveDocumentTypeFromRoute();
      if (!documentId.value && documentStatus.value === 'draft' && !documentNumber.value) {
        await loadNextNumberPreview();
      }
    }
  );

  const displayDocumentNumber = computed(() => {
    if (documentNumber.value) {
      return documentNumber.value;
    }
    if (nextNumberPreview.value) {
      return nextNumberPreview.value;
    }
    return '';
  });

  const isIssued = computed(() => documentStatus.value === 'issued');
  const isDeGobdLocked = computed(
    // GoBD (DE companies): an issued document is immutable - corrections go
    // through storno or a credit note, never a retro-edit.
    () => company.value?.jurisdiction === 'eu_de' && documentStatus.value === 'issued',
  );
  const isLocked = computed(
    () => ['paid', 'cancelled'].includes(documentStatus.value) || isDeGobdLocked.value,
  );
  const canUpdate = computed(
    () => documentStatus.value === 'draft'
      || (documentStatus.value === 'issued' && !isDeGobdLocked.value),
  );
  const defaultVat = computed(() => Number(company.value?.vat_rate_default ?? 23));
  const isUsCompany = computed(() => company.value?.jurisdiction === 'us');
  const vatPolicy = useCompanyVatPolicy();
  const usesStripeUsTax = computed(
    () =>
      isUsCompany.value
      && (appSettingsFromCompany(company.value).us_sales_tax_provider === 'stripe_tax')
  );

  const defaultWarehouseIdValue = computed(() => defaultWarehouseId(warehouses.value));

  const serverTotals = ref<{
    subtotal: number;
    tax: number;
    total: number;
    tax_breakdown: { label?: string | null; tax_amount: string }[];
  } | null>(null);
  let usTaxPreviewTimer: ReturnType<typeof setTimeout> | null = null;

  const form = reactive({
    title: '',
    company_contact_id: '',
    store_id: '',
    issue_date: localIsoDate(),
    delivery_date: '',
    due_date: '',
    variable_symbol: '',
    constant_symbol: '',
    specific_symbol: '',
    currency: 'EUR',
    discount_percent: 0,
    note_above_lines: '',
    note_footer: '',
    internal_note: '',
    pdf_locale: 'sk',
    pdf_bank_qr: 'auto',
    pdf_show_signature: true,
    pdf_show_payment_info: true,
    payment_bank_enabled: true,
    payment_btc_enabled: false,
    // Explicit number series (a Bitcoin series); '' = default series of the type.
    number_series_id: '',
    lines: [] as InvoiceLineForm[],
  });

  const persistedSignedDocument = computed(() =>
    local && documentId.value && form.lines.some(line => isSignedInvoiceLine(line.quantity, line.unit_price))
      ? local.documentApi(documentId.value as DocumentId)
      : null,
  );
  const storedSignedDocument = computed(() => {
    const document = persistedSignedDocument.value;
    if (!document || !hasHistoricalSignedSource(existingLocalDocument(), true)) return null;
    const saved = payloadFromApiDocument(document);
    const current = payload();
    // Historical source amounts remain authoritative only for unchanged input.
    return current.type === saved.type && current.currency === saved.currency
      && current.company_contact_id === saved.company_contact_id
      && current.discount_percent === saved.discount_percent
      && JSON.stringify(current.lines) === JSON.stringify(saved.lines)
      ? document : null;
  });

  const selectedContact = computed(
    () => contacts.value.find((c) => c.id === form.company_contact_id) ?? null
  );

  const neighborIndex = computed(() =>
    documentId.value ? neighborIds.value.indexOf(documentId.value) : -1
  );

  const pdfUrl = computed(() => {
    if (!documentId.value || documentStatus.value === 'draft') return '';
    return `${window.location.origin}/invoicing/companies/${companyId.value}/documents/${documentId.value}/pdf`;
  });

  const btcPayUrl = computed(() => {
    if (localFirst) {
      if (!form.payment_btc_enabled || documentStatus.value === 'draft' || documentStatus.value === 'paid') {
        return '';
      }
      return localBtcpayCheckoutLink.value;
    }
    if (!paymentToken.value || !form.payment_btc_enabled || documentStatus.value === 'draft') {
      return '';
    }
    return `${window.location.origin}/pay/i/${paymentToken.value}`;
  });

  const previewForm = computed(() => ({
    title: form.title,
    number: displayDocumentNumber.value,
    issue_date: form.issue_date,
    delivery_date: form.delivery_date,
    due_date: form.due_date,
    variable_symbol: form.variable_symbol,
    currency: form.currency,
    discount_percent: form.discount_percent,
    note_above_lines: form.note_above_lines,
    note_footer: form.note_footer,
    payment_bank_enabled: form.payment_bank_enabled,
    pdf_show_signature: form.pdf_show_signature,
    pdf_show_payment_info: form.pdf_show_payment_info,
    lines: storedSignedDocument.value ? form.lines : form.lines.map(line => {
      const current = { ...line };
      delete current.historical_line_total;
      return current;
    }),
  }));

  const showLineTaxColumn = computed(() =>
    vatPolicy.showsVatRateColumn(company.value, selectedContact.value),
  );

  function lineTaxApplies() {
    if (isUsCompany.value) {
      return true;
    }
    // Contact-aware: §4 payer invoicing an EU VAT-registered business
    // (reverse charge) charges no VAT.
    return vatPolicy.calculatesVatAmounts(company.value, selectedContact.value);
  }

  function lineTaxRate(line: InvoiceLineForm) {
    return vatPolicy.resolveLineTaxRate(
      company.value,
      selectedContact.value,
      line.tax_rate ?? defaultVat.value,
    );
  }

  function calcTotals() {
    if (form.lines.some(line => isSignedInvoiceLine(line.quantity, line.unit_price))) {
      const totals = calcDocumentTotals(payload().lines, form.discount_percent, defaultVat.value,
        () => lineTaxApplies(), line => lineTaxRate(line as InvoiceLineForm),
        appSettingsFromCompany(company.value).rounding_method,
      );
      return { subtotal: Number(totals.subtotal), tax: Number(totals.taxTotal), total: Number(totals.total) };
    }
    let subtotal = 0;
    let tax = 0;
    for (const line of form.lines) {
      const net =
        (line.quantity || 0) * (line.unit_price || 0) * (1 - (line.line_discount_percent || 0) / 100);
      const lineTax = lineTaxApplies() ? net * (lineTaxRate(line) / 100) : 0;
      subtotal += net;
      tax += lineTax;
    }
    const gross = subtotal + tax;
    const total = gross * (1 - (form.discount_percent || 0) / 100);
    if (form.discount_percent > 0 && gross > 0) {
      const ratio = total / gross;
      subtotal *= ratio;
      tax *= ratio;
    }
    return { subtotal, tax, total };
  }

  const previewTotals = computed(() => {
    if (storedSignedDocument.value) {
      const document = storedSignedDocument.value;
      return {
        subtotal: Number(document.subtotal),
        tax: Number(document.tax_total),
        total: Number(document.total),
      };
    }
    if (serverTotals.value) {
      return {
        subtotal: serverTotals.value.subtotal,
        tax: serverTotals.value.tax,
        total: serverTotals.value.total,
        tax_breakdown: serverTotals.value.tax_breakdown,
      };
    }
    return { ...calcTotals(), tax_breakdown: [] as { label?: string | null; tax_amount: string }[] };
  });

  function lineTotalDisplay(line: InvoiceLineForm) {
    if (storedSignedDocument.value && line.historical_line_total !== undefined) return line.historical_line_total;
    if (form.lines.some(item => isSignedInvoiceLine(item.quantity, item.unit_price))) {
      return signedLineAmounts({ quantity: line.quantity || 0, unitPrice: line.unit_price || 0,
        discount: line.line_discount_percent || 0, taxRate: lineTaxApplies() ? lineTaxRate(line) : 0 },
        appSettingsFromCompany(company.value).rounding_method,
      ).gross;
    }
    const net =
      (line.quantity || 0) * (line.unit_price || 0) * (1 - (line.line_discount_percent || 0) / 100);
    const lineTax = lineTaxApplies() ? net * (lineTaxRate(line) / 100) : 0;
    return net + lineTax;
  }

  async function refreshUsSalesTaxPreview() {
    if (!usesStripeUsTax.value || !companyId.value || form.lines.length === 0 || storedSignedDocument.value) {
      serverTotals.value = null;
      return;
    }
    try {
      const res = await invoicingApi.usSalesTax.preview<{
        subtotal: string;
        tax_total: string;
        total: string;
        tax_breakdown?: { label?: string | null; tax_amount: string }[];
      }>(companyId.value, {
        company_contact_id: form.company_contact_id || null,
        currency: form.currency,
        discount_percent: form.discount_percent,
        lines: form.lines.map((l) => ({
          name: l.name || 'Line',
          description: l.description || null,
          quantity: l.quantity,
          unit: l.unit,
          unit_price: l.unit_price,
          line_discount_percent: l.line_discount_percent || 0,
          tax_rate: l.tax_rate ?? defaultVat.value,
        })),
      });
      const data = res;
      serverTotals.value = {
        subtotal: parseFloat(data.subtotal),
        tax: parseFloat(data.tax_total),
        total: parseFloat(data.total),
        tax_breakdown: data.tax_breakdown ?? [],
      };
    } catch {
      serverTotals.value = null;
    }
  }

  function scheduleUsSalesTaxPreview() {
    if (!usesStripeUsTax.value) {
      serverTotals.value = null;
      return;
    }
    if (usTaxPreviewTimer) clearTimeout(usTaxPreviewTimer);
    usTaxPreviewTimer = setTimeout(() => {
      void refreshUsSalesTaxPreview();
    }, 400);
  }

  watch(
    () => [
      form.lines,
      form.company_contact_id,
      form.discount_percent,
      form.currency,
      usesStripeUsTax.value,
    ],
    () => scheduleUsSalesTaxPreview(),
    { deep: true }
  );

  function newLine(): InvoiceLineForm {
    return {
      name: '',
      description: '',
      quantity: 1,
      unit: DEFAULT_INVOICE_LINE_UNIT,
      unit_price: 0,
      line_discount_percent: 0,
      tax_rate: vatPolicy.resolveLineTaxRate(company.value, selectedContact.value, defaultVat.value),
      company_stock_item_id: null,
      company_warehouse_id: defaultWarehouseIdValue.value || null,
      stock_quantity_hint: null,
      stock_quantities_by_warehouse: {},
      warehouse_deduct_on_issue: null,
    };
  }

  watch([selectedContact, () => company.value?.vat_status], () => {
    if (storedSignedDocument.value) return;
    const rate = vatPolicy.resolveLineTaxRate(company.value, selectedContact.value, defaultVat.value);
    for (const line of form.lines) {
      line.tax_rate = rate;
    }
  });

  function parseTags(): string[] {
    return tagsInput.value
      .split(',')
      .map((s) => s.trim())
      .filter(Boolean);
  }

  function payload() {
    return {
      ...form,
      // Series exist only in the local-first database; '' = default series.
      number_series_id: local ? (form.number_series_id || null) : undefined,
      type: documentType.value,
      variable_symbol: documentVariableSymbol(
        form.variable_symbol,
        documentNumber.value || displayDocumentNumber.value || nextNumberPreview.value,
      ) ?? '',
      tags: parseTags(),
      lines: form.lines.map((l) => ({
        name: l.name,
        description: l.description || null,
        quantity: l.quantity,
        unit: l.unit,
        unit_price: l.unit_price,
        line_discount_percent: l.line_discount_percent || 0,
        tax_rate: l.tax_rate ?? defaultVat.value,
        company_stock_item_id: l.company_stock_item_id || null,
        company_warehouse_id: l.quantity < 0 && !l.company_stock_item_id ? null : l.company_warehouse_id || null,
      })),
    };
  }

  const KNOWN_ISSUE_ERROR_CODES = new Set([
    'validation',
    'issued_locked',
    'issue',
    'issue_requires_online',
    'reserve_failed',
    'company_limit',
    'not_draft',
    'series_update_failed',
    'no_default_series',
    'number_collision',
    'number_series_missing',
    'series_changed_after_reservation',
    'bitcoin_series_requires_store',
    'bitcoin_series_requires_btc_payment',
    'bitcoin_series_payment_locked',
    'series_purpose_conflict',
    'bitcoin_credit_note_requires_series',
    'credit_note_source_unavailable',
  ]);

  // True when the last issue attempt was blocked by the server company limit
  // (local-first: the Evolu company count can exceed the server limit, which
  // only trips at the first document number allocation). Drives the buy-slot CTA.
  const companyLimitBlocked = ref(false);

  function extractError(rawError: unknown) {
    companyLimitBlocked.value = false;
    const localMessage = asApiError(rawError).message;
    if (localMessage && ['invalid_document_line', 'document_save_unconfirmed', 'document_save_missing'].includes(localMessage)) {
      return t(`invoicing.${localMessage}`);
    }
    if (localMessage && ["positive_total_required", "positive_quantity_required", "nonzero_quantity_required", "deduction_stock_not_supported", "unsupported_negative_lines"].includes(localMessage)) {
      return t(`invoicing.issue_error_${localMessage}`);
    }
    if (rawError instanceof Error && rawError.message && !KNOWN_ISSUE_ERROR_CODES.has(rawError.message)) {
      return rawError.message;
    }
    const e = asApiError(rawError);
    if (e.message === 'issue_requires_online') {
      return t('invoicing.issue_requires_online');
    }
    if (e.message && [
      'number_series_missing',
      'series_changed_after_reservation',
      'bitcoin_series_requires_store',
      'bitcoin_series_requires_btc_payment',
      'bitcoin_series_payment_locked',
      'series_purpose_conflict',
      'bitcoin_credit_note_requires_series',
      'credit_note_source_unavailable',
    ].includes(e.message)) {
      return t(`invoicing.issue_error_${e.message}`);
    }
    if (
      e.message === 'company_limit'
      || (e.response?.status === 403
        && (e.response?.data as { code?: string } | undefined)?.code === 'company_limit')
    ) {
      companyLimitBlocked.value = true;
      return t('invoicing.company_limit_issue_error');
    }
    const fieldErrors = e.response?.data?.errors;
    if (fieldErrors && typeof fieldErrors === 'object') {
      for (const messages of Object.values(fieldErrors)) {
        if (Array.isArray(messages) && messages[0]) {
          return String(messages[0]);
        }
      }
    }
    return (
      e.response?.data?.message
      || e.response?.data?.errors?.status?.[0]
      || e.response?.data?.errors?.store_id?.[0]
      || e.response?.data?.errors?.document?.[0]
      || (e.message === 'issued_locked' ? t('invoicing.issued_locked_gobd') : null)
      || (e.message === 'validation' ? t('invoicing.company_save_validation_error') : null)
      || (e.message === 'issue' || e.message === 'reserve_failed' || e.message === 'not_draft' || e.message === 'series_update_failed' || e.message === 'no_default_series' || e.message === 'number_collision'
        ? t('invoicing.issue_error')
        : null)
      || t('common.error')
    );
  }

  /** Display rule for the accountant of a shared company - see seriesDocumentVisibility.ts. */
  function isHiddenFromThisMember(row: import('../evolu/documentMap').EvoluDocumentRow): boolean {
    if (!local || !hidesSeriesExcludedDocuments(String(row.companyId))) return false;
    return isSeriesExcludedDocument(
      row,
      toAppRows<EvoluNumberSeriesRow>(local.seriesRows.value),
      toAppRows<import('../evolu/documentMap').EvoluDocumentRow>(local.documentRows.value),
    );
  }

  function existingLocalDocument(id = documentId.value) {
    if (!local || !id) return null;
    return (
      toAppRows<import('../evolu/documentMap').EvoluDocumentRow>(local.documentRows.value)
        .find((row) => row.id === id)
    ) ?? null;
  }

  function localSaveOptions(id = documentId.value) {
    return {
      ...localTaxHelpers(),
      documentId: id as DocumentId | undefined,
      existingDocument: existingLocalDocument(id),
      // Edit + re-freeze (audit F2): saving an issued document appends a new
      // snapshot version with the current supplier/buyer. DE companies are
      // exempt from re-freezing by design - their issued documents are
      // immutable (GoBD), enforced below.
      refreezeContext: {
        company: (company.value as Record<string, unknown> | null) ?? null,
        contact: (selectedContact.value as Record<string, unknown> | null) ?? null,
      },
      lockIssuedContent: company.value?.jurisdiction === 'eu_de',
    };
  }

  async function persistLocalDraftBeforeIssue(): Promise<void> {
    if (!local || !documentId.value) return;
    await local.refreshAll();
    const saveResult = local.saveLocalDocument(
      local.evolu,
      companyId.value as CompanyId,
      payload() as DocumentSavePayload,
      localSaveOptions(),
    );
    if (!saveResult.ok) {
      throw new Error(typeof saveResult.error === 'string' ? saveResult.error : 'validation');
    }
    await local.refreshAll();
  }

  async function applyDocument(d: any) {
    const editor = captureDocumentSubmission();
    documentType.value =
      d.type === 'proforma'
        ? 'proforma'
        : d.type === 'quote'
          ? 'quote'
          : d.type === 'credit_note'
            ? 'credit_note'
            : d.type === 'delivery_note'
              ? 'delivery_note'
              : d.type === 'order_received'
                ? 'order_received'
                : 'invoice';
    quoteStatus.value = d.quote_status ?? null;
    resolvedQuoteStatus.value = d.resolved_quote_status ?? d.quote_status ?? null;
    sourceDocument.value = d.source_document ?? null;
    finalInvoice.value = d.final_invoice ?? null;
    documentStatus.value = d.status;
    canDelete.value = Boolean(d.can_delete);
    canCancel.value = Boolean(d.can_cancel);
    canUnmarkPaid.value = Boolean(d.can_unmark_paid);
    documentNumber.value = d.number || '';
    nextNumberPreview.value = '';
    bitcoinPrefill.value = null;
    bitcoinManualChoice.value = false;
    paymentToken.value = d.payment_token ?? null;
    paidAt.value = d.paid_at;
    paidPaymentMethod.value = d.paid_payment_method ?? null;
    serverBuyerSnapshot.value = d.buyer_snapshot ?? null;
    amountPaid.value = parseDocumentAmountPaid(d.amount_paid);
    bankMatch.value = d.bank_match ?? null;
    tagsInput.value = (d.tags || []).join(', ');
    const hasDeductions = (d.lines || []).some((line: { quantity: unknown; unit_price: unknown }) => isSignedInvoiceLine(line.quantity, line.unit_price));
    const preserveHistoricalLines = hasHistoricalSignedSource(existingLocalDocument(), hasDeductions);
    Object.assign(form, {
      title: d.title || '',
      company_contact_id: d.company_contact_id || '',
      store_id: d.store_id || '',
      issue_date: d.issue_date?.slice(0, 10) || form.issue_date,
      delivery_date: d.delivery_date?.slice(0, 10) || '',
      due_date: d.due_date?.slice(0, 10) || '',
      variable_symbol: documentVariableSymbol(d.variable_symbol, d.number) ?? '',
      constant_symbol: d.constant_symbol || '',
      specific_symbol: d.specific_symbol || '',
      currency: d.currency || 'EUR',
      discount_percent: parseFloat(d.discount_percent) || 0,
      note_above_lines: d.note_above_lines || '',
      note_footer: d.note_footer || '',
      internal_note: d.internal_note || '',
      pdf_locale: d.pdf_locale || 'sk',
      pdf_bank_qr: d.pdf_bank_qr || 'auto',
      pdf_show_signature: d.pdf_show_signature ?? true,
      pdf_show_payment_info: d.pdf_show_payment_info ?? true,
      payment_bank_enabled: d.payment_bank_enabled,
      payment_btc_enabled: d.payment_btc_enabled,
      number_series_id: d.number_series_id || '',
      lines: (d.lines || []).map((l: any) => ({
        name: l.name,
        description: l.description || '',
        quantity: parseFloat(l.quantity),
        unit: l.unit || DEFAULT_INVOICE_LINE_UNIT,
        unit_price: parseFloat(l.unit_price),
        line_discount_percent: parseFloat(l.line_discount_percent) || 0,
        tax_rate: hasDeductions ? Number(l.tax_rate) : parseFloat(l.tax_rate) || defaultVat.value,
        ...(preserveHistoricalLines ? { historical_line_total: Number(l.line_total) } : {}),
        company_stock_item_id: l.company_stock_item_id || null,
        company_warehouse_id: l.company_warehouse_id ?? null,
        stock_quantity_hint: null,
        stock_quantities_by_warehouse: {},
        warehouse_deduct_on_issue: null,
      })),
    });
    if (documentStatus.value === 'draft' && !documentNumber.value) {
      await loadNextNumberPreview();
      if (!editor.isCurrent()) return;
    }
    const numberForTitle = documentNumber.value || nextNumberPreview.value;
    // An empty title is stored as the "Document" fallback (copies, credit
    // notes, imports) - a draft gets the type's title instead.
    if ((!form.title || (documentStatus.value === 'draft' && form.title === 'Document')) && numberForTitle) {
      const prefixKey = isProforma.value
        ? 'invoicing.proforma_title_prefix'
        : isQuote.value
          ? 'invoicing.quote_title_prefix'
          : isCreditNote.value
            ? 'invoicing.credit_note_title_prefix'
            : 'invoicing.invoice_title_prefix';
      form.title = `${t(prefixKey)} ${numberForTitle}`;
    }
    if (form.lines.length === 0) form.lines.push(newLine());

    applyPaymentDefaults();
  }

  async function loadNextNumberPreview() {
    const editor = captureDocumentSubmission();
    const id = companyId.value;
    const type = documentType.value;
    // The preview answers for THIS series: when the Bitcoin switch is moved
    // again before it arrives, an older answer must not overwrite the newer.
    const seriesAtRequest = form.number_series_id;
    let number: string;
    if (local) {
      await local.refreshAll();
      if (!editor.isCurrent()) return;
      number = await local.previewNumberAsync(id as CompanyId, type, seriesAtRequest || null);
      if (form.number_series_id !== seriesAtRequest) return;
    } else {
      try {
        const preview = await invoicingApi.numberSeries.preview<{ next_number?: string }>(id, { type });
        number = preview?.next_number ?? '';
      } catch {
        number = '';
      }
    }
    if (!editor.isCurrent()) return;
    nextNumberPreview.value = number;

    if (
      !documentId.value
      && documentStatus.value === 'draft'
      && !documentNumber.value
      && nextNumberPreview.value
      && !form.variable_symbol.trim()
    ) {
      form.variable_symbol = documentVariableSymbol(null, nextNumberPreview.value) ?? '';
    }
  }

  function resetDocumentStateForNewDraft() {
    documentStatus.value = 'draft';
    documentNumber.value = '';
    nextNumberPreview.value = '';
    paidAt.value = null;
    paidPaymentMethod.value = null;
    serverBuyerSnapshot.value = null;
    frozenIssuedContent.value = null;
    amountPaid.value = null;
    bankMatch.value = null;
    paymentToken.value = null;
    sourceDocument.value = null;
    finalInvoice.value = null;
    quoteStatus.value = null;
    resolvedQuoteStatus.value = null;
    canDelete.value = false;
    canCancel.value = false;
    canUnmarkPaid.value = false;
    tagsInput.value = '';
    error.value = '';
    success.value = '';
    localBtcpayCheckoutLink.value = '';
    localBtcpayInvoiceId.value = '';
    stopLocalBtcpayPolling();

    // Local calendar date - the numbering period follows it (UTC is the
    // previous day around midnight in Central Europe).
    const today = localIsoDate();
    Object.assign(form, {
      title: '',
      company_contact_id: '',
      store_id: '',
      issue_date: today,
      delivery_date: '',
      due_date: '',
      variable_symbol: '',
      constant_symbol: '',
      specific_symbol: '',
      currency: company.value?.default_currency || 'EUR',
      discount_percent: 0,
      note_above_lines: '',
      note_footer: company.value?.legal_footer_note || '',
      internal_note: '',
      pdf_locale: defaultPdfLocaleForJurisdiction(String(company.value?.jurisdiction ?? '')),
      pdf_bank_qr: 'auto',
      pdf_show_signature: true,
      pdf_show_payment_info: true,
      payment_bank_enabled: true,
      payment_btc_enabled: false,
      number_series_id: '',
      lines: [] as InvoiceLineForm[],
    });
    bitcoinPrefill.value = null;
    bitcoinManualChoice.value = false;
    documentType.value = resolveDocumentTypeFromRoute();
  }

  async function initNewDraft() {
    const editor = captureDocumentSubmission();
    editorReady.value = false;
    resetDocumentStateForNewDraft();
    form.lines.push(newLine());
    applyPaymentDefaults();
    applyQuoteDueDefault();
    const app = appSettingsFromCompany(company.value);
    if (!form.constant_symbol) form.constant_symbol = app.default_constant_symbol;
    if (documentType.value === 'quote') {
      form.payment_bank_enabled = false;
      form.payment_btc_enabled = false;
      form.pdf_show_payment_info = false;
    } else {
      form.payment_bank_enabled = app.show_pay_by_square;
    }
    await loadNextNumberPreview();
    if (!editor.isCurrent()) return;
    const numberForTitle = documentNumber.value || nextNumberPreview.value;
    if (!form.title && numberForTitle) {
      const prefixKey = isProforma.value
        ? 'invoicing.proforma_title_prefix'
        : isQuote.value
          ? 'invoicing.quote_title_prefix'
          : isCreditNote.value
            ? 'invoicing.credit_note_title_prefix'
            : 'invoicing.invoice_title_prefix';
      form.title = `${t(prefixKey)} ${numberForTitle}`;
    }
    editorReady.value = true;
  }

  // ---- Bitcoin invoice -------------------------------------------------
  // The switch on the form stores nothing of its own: it selects the
  // company's Bitcoin series (form.number_series_id). Everything else - the
  // number, the e-faktura indicator, the forced BTC payment, the badge on
  // the detail - is derived from that one field through seriesProfile.

  const localSeries = computed<EvoluNumberSeriesRow[]>(() =>
    local?.seriesRows ? toAppRows<EvoluNumberSeriesRow>(local.seriesRows.value) : [],
  );

  /** The company's Bitcoin series for the current document type, if any. */
  const bitcoinSeries = computed(() =>
    localSeries.value.find(
      (row) =>
        row.companyId === companyId.value
        && row.documentType === documentType.value
        && row.purpose === BITCOIN_SERIES_PURPOSE,
    ) ?? null,
  );

  const seriesProfile = computed(() =>
    resolveDocumentSeriesProfile(
      {
        ...(documentId.value ? { id: documentId.value } : {}),
        companyId: companyId.value,
        documentType: documentType.value,
        numberSeriesId: form.number_series_id || null,
        sourceDocumentId: sourceDocument.value?.id ?? null,
      },
      localSeries.value,
      local ? toAppRows<EvoluDocumentRow>(local.documentRows.value) : [],
    ),
  );

  const isBitcoinDocument = computed(() => seriesProfile.value.bitcoin);

  /**
   * The switch is offered when the company has a Bitcoin series for this
   * document type and - for an invoice, which must be payable in Bitcoin -
   * a linked BTCPay store. A document that already is a Bitcoin document
   * always shows it (so it can be seen, and on a draft switched off).
   */
  const bitcoinDocumentAvailable = computed(() => {
    if (!local) return false;
    if (isBitcoinDocument.value) return true;
    if (!bitcoinSeries.value) return false;
    return documentType.value === 'credit_note' || linkedStores.value.length > 0;
  });

  /**
   * What is still missing before the switch can be offered on an invoice.
   * Shown as a link on the form, so the feature can be found from the place
   * where it is needed and not only from the number series settings.
   */
  const bitcoinDocumentSetup = computed<'store' | 'series' | null>(() => {
    if (!local || !company.value) return null;
    if (documentType.value !== 'invoice' || bitcoinDocumentAvailable.value) return null;
    return linkedStores.value.length === 0 ? 'store' : 'series';
  });

  /** Why the switch is on: null = the user's own choice. */
  const bitcoinPrefill = ref<'contact' | null>(null);
  /** The user touched the switch on this draft - on or off, it stays theirs. */
  const bitcoinManualChoice = ref(false);

  async function setBitcoinDocument(enabled: boolean, source: 'manual' | 'contact' = 'manual') {
    if (!local || isLocked.value || documentStatus.value !== 'draft') return;
    const series = bitcoinSeries.value;
    if (enabled && (!series || !bitcoinDocumentAvailable.value)) return;

    const editor = captureDocumentSubmission();
    const previousPreview = nextNumberPreview.value;
    form.number_series_id = enabled && series ? String(series.id) : '';
    bitcoinPrefill.value = enabled && source === 'contact' ? 'contact' : null;
    if (source === 'manual') bitcoinManualChoice.value = true;

    if (documentType.value === 'invoice') {
      if (enabled) {
        form.payment_btc_enabled = true;
        form.payment_bank_enabled = false;
        form.pdf_show_payment_info = true;
        const store = linkedStores.value[0];
        if (store) form.store_id = store.id;
      } else {
        form.payment_bank_enabled = appSettingsFromCompany(company.value).show_pay_by_square;
        form.payment_btc_enabled = linkedStores.value.length > 0;
      }
    }

    if (documentNumber.value) return;
    const switchedSeries = form.number_series_id;
    await loadNextNumberPreview();
    // The editor moved on to another document while the preview loaded, or
    // the switch was moved again - title and variable symbol are not this
    // call's to rewrite.
    if (!editor.isCurrent() || form.number_series_id !== switchedSeries) return;
    // Title and variable symbol were rendered from the other series' preview.
    const preview = nextNumberPreview.value;
    if (previousPreview && preview && previousPreview !== preview) {
      if (form.title.includes(previousPreview)) {
        form.title = form.title.replace(previousPreview, preview);
      }
      if (form.variable_symbol.trim() === (documentVariableSymbol(null, previousPreview) ?? '')) {
        form.variable_symbol = documentVariableSymbol(null, preview) ?? '';
      }
    }
  }

  /**
   * Contact preference: a buyer marked "pays in Bitcoin" switches a draft to
   * the Bitcoin series. The user's own choice wins - once the switch was
   * touched by hand, picking another buyer no longer moves it.
   */
  async function applyContactBitcoinPreference(contact: { prefers_bitcoin?: boolean } | null | undefined) {
    if (!local || isLocked.value || documentStatus.value !== 'draft') return;
    if (bitcoinManualChoice.value) return;
    const prefers = contact?.prefers_bitcoin === true;
    if (prefers && !isBitcoinDocument.value && bitcoinDocumentAvailable.value && bitcoinSeries.value) {
      await setBitcoinDocument(true, 'contact');
    } else if (!prefers && isBitcoinDocument.value && bitcoinPrefill.value === 'contact') {
      await setBitcoinDocument(false, 'contact');
    }
  }

  function applyPaymentDefaults() {
    if (storedSignedDocument.value) return;
    const stores = linkedStores.value;
    if (stores.length === 0) {
      return;
    }
    if (!form.store_id) {
      form.store_id = stores[0].id;
    }
    if (!documentId.value) {
      form.payment_btc_enabled = documentType.value !== 'quote' && documentType.value !== 'credit_note';
    }
  }

  function applyQuoteDueDefault() {
    if (documentType.value !== 'quote' || documentId.value || form.due_date) {
      return;
    }
    const base = new Date(form.issue_date || new Date().toISOString().slice(0, 10));
    base.setDate(base.getDate() + 14);
    form.due_date = base.toISOString().slice(0, 10);
  }

  async function loadCompanyAndContacts() {
    const editor = captureDocumentSubmission();
    if (local) {
      if (!storesStore.stores.length) {
        await storesStore.fetchStores();
      }
      await local.refreshAll();
      if (!editor.isCurrent()) return;
      company.value = local.companyApi(editor.companyId);
      linkedStores.value = company.value?.stores ?? [];
      contacts.value = local.contactsForCompany(companyId.value);
      warehouses.value = [];

      if (company.value) {
        form.currency = company.value.default_currency || 'EUR';
        if (!form.note_footer) form.note_footer = company.value.legal_footer_note || '';
      }
      applyPaymentDefaults();

      if (!documentId.value) {
        const app = appSettingsFromCompany(company.value);
        if (!form.constant_symbol) form.constant_symbol = app.default_constant_symbol;
        documentType.value = resolveDocumentTypeFromRoute();
        if (documentType.value === 'quote') {
          form.payment_bank_enabled = false;
          form.payment_btc_enabled = false;
          form.pdf_show_payment_info = false;
        } else {
          form.payment_bank_enabled = app.show_pay_by_square;
        }
        applyQuoteDueDefault();
      }
      return;
    }

    const profile = await invoicingApi.companies.get<InvoicingCompanyRecord>(editor.companyId);
    if (!editor.isCurrent()) return;
    company.value = profile;
    linkedStores.value = company.value?.stores ?? [];
    form.currency = company.value?.default_currency || 'EUR';
    if (!form.note_footer) form.note_footer = company.value?.legal_footer_note || '';

    applyPaymentDefaults();

    if (!documentId.value) {
      const app = appSettingsFromCompany(company.value);
      if (!form.constant_symbol) form.constant_symbol = app.default_constant_symbol;
      documentType.value = resolveDocumentTypeFromRoute();
      if (documentType.value === 'quote') {
        form.payment_bank_enabled = false;
        form.payment_btc_enabled = false;
        form.pdf_show_payment_info = false;
      } else {
        form.payment_bank_enabled = app.show_pay_by_square;
      }
      applyQuoteDueDefault();
    }

    const customers = await invoicingApi.contacts.list<CompanyContactRow>(editor.companyId);
    if (!editor.isCurrent()) return;
    contacts.value = customers.data;
    const locations = await invoicingApi.warehouses.list<WarehouseRow>(editor.companyId);
    if (editor.isCurrent()) warehouses.value = locations.filter(w => w.is_active);
  }

  watch(documentType, async () => {
    if (documentStatus.value === 'draft' && !documentNumber.value) {
      await loadNextNumberPreview();
    }
  });

  let draftPromotion: { from: typeof router.currentRoute.value; path: string } | null = null;
  let promotedRoute: typeof router.currentRoute.value | null = null;
  watch(router.currentRoute, (to, from) => {
    if (draftPromotion?.from === from && draftPromotion.path === to.fullPath && !to.redirectedFrom) {
      promotedRoute = to;
    } else if (from.name !== to.name || from.params.companyId !== to.params.companyId || from.params.documentId !== to.params.documentId) {
      editorReady.value = false;
      editorRevision.value++;
    }
  }, { flush: 'sync' });

  function captureDocumentSubmission() {
    const revision = editorRevision.value;
    return {
      companyId: companyId.value as CompanyId,
      documentId: documentId.value as DocumentId | undefined,
      isCurrent: () => !disposed && editorRevision.value === revision,
    };
  }

  watch([companyId, documentId, () => route.name], async ([company, id, name], [previousCompany, prevId, previousName]) => {
    // The active editor already holds the draft created by this submission.
    const editor = captureDocumentSubmission();
    if (!prevId && id && router.currentRoute.value === promotedRoute) return;
    if (!company) return;
    const companyChanged = company !== previousCompany;
    if (companyChanged) {
      await loadCompanyAndContacts();
      if (!editor.isCurrent()) return;
    }
    if (id && (id !== prevId || companyChanged || name !== previousName)) {
      await reloadDocument();
    } else if (!id && (prevId || companyChanged || (name !== previousName && NEW_DOCUMENT_ROUTE_NAMES.has(String(name))))) {
      await initNewDraft();
    }
  });

  /**
   * Newest frozen snapshot of the displayed document (audit F2). The detail
   * render uses its supplier/buyer for non-draft documents so a later edit
   * of the contact or company row cannot rewrite an issued document.
   */
  const frozenIssuedContent = ref<IssuedDocumentSnapshotV1 | null>(null);
  const previewContact = computed(() => resolveInvoicePreviewContact<Record<string, unknown>>(
    documentStatus.value, selectedContact.value, frozenIssuedContent.value, serverBuyerSnapshot.value,
  ));

  async function refreshFrozenIssuedContent() {
    const editor = captureDocumentSubmission();
    const id = documentId.value;
    frozenIssuedContent.value = null;
    if (!local || !id) return;
    try {
      const rows = toAppRows<EvoluDocumentSnapshotRow>(
        await local.evolu.loadQuery(allDocumentSnapshotsQuery),
      );
      if (!editor.isCurrent()) return;
      const latest = latestSnapshotRowForDocument(rows, id);
      if (!latest) return;
      const parsed = parseIssuedSnapshotRow(latest);
      if (parsed.ok) frozenIssuedContent.value = parsed.value;
    } catch {
      // Render falls back to live rows.
    }
  }

  async function reloadDocument() {
    const editor = captureDocumentSubmission();
    const id = editor.documentId;
    if (!id) return;
    editorReady.value = false;
    let doc;
    if (local) {
      await local.refreshAll();
      if (!editor.isCurrent()) return;
      const row = existingLocalDocument(id);
      doc = row?.companyId === editor.companyId && !isHiddenFromThisMember(row) ? local.documentApi(id) : null;
      if (!doc) {
        resetDocumentStateForNewDraft();
        error.value = t('errors.not_found');
        return;
      }
      error.value = '';
    } else {
      doc = await invoicingApi.documents.get(editor.companyId, id);
      if (!doc || !editor.isCurrent()) return;
    }
    await applyDocument(doc);
    if (!editor.isCurrent()) return;
    editorReady.value = true;
    if (local) {
      await refreshFrozenIssuedContent();
      if (editor.isCurrent()) await loadLocalBtcpayCheckout();
    }
  }

  function buildCurrentEphemeralSnapshot() {
    const storedDocument = storedSignedDocument.value;
    const p = payload();
    const signed = p.lines.some(line => isSignedInvoiceLine(line.quantity, line.unit_price));
    // Snapshot payloads are loose records (frozen snapshots override with
    // partial data); buildEphemeralSnapshot takes Record<string, unknown>.
    let companyForSnapshot: Record<string, unknown> | null = company.value;
    if (localFirst && local?.evolu && companyId.value && companyForSnapshot) {
      const emailSettings = resolveLocalEmailSettingsForBridge(
        local.evolu,
        companyId.value as CompanyId,
        {},
      );
      companyForSnapshot = { ...companyForSnapshot, email_settings: emailSettings };
    }
    // Non-draft documents take supplier/buyer from the frozen snapshot (audit
    // F2); document content stays form-driven so unsaved edits still preview,
    // and every save of an issued document re-freezes the snapshot to match.
    let contactForSnapshot: Record<string, unknown> | null = selectedContact.value;
    const frozen = documentStatus.value !== 'draft' ? frozenIssuedContent.value : null;
    if (frozen) {
      companyForSnapshot = {
        ...(companyForSnapshot ?? {}),
        ...frozen.company,
        vat_rate_default: Number(frozen.company.vat_rate_default ?? 0) || 0,
      };
      contactForSnapshot = frozen.contact ? { ...frozen.contact } : null;
    }
    // Source amounts must use the same supplier/buyer VAT policy emitted below.
    const snapshotDefaultVat = Number(companyForSnapshot?.vat_rate_default ?? 0);
    const totals = signed ? calcDocumentTotals(p.lines, p.discount_percent, snapshotDefaultVat,
      () => vatPolicy.calculatesVatAmounts(companyForSnapshot, contactForSnapshot),
      line => vatPolicy.resolveLineTaxRate(companyForSnapshot, contactForSnapshot, line.tax_rate ?? snapshotDefaultVat),
      appSettingsFromCompany(companyForSnapshot).rounding_method,
    ) : null;
    return buildEphemeralSnapshot(
      companyForSnapshot,
      contactForSnapshot,
      {
        type: documentType.value,
        status: documentStatus.value,
        title: form.title,
        number: documentNumber.value || displayDocumentNumber.value,
        variable_symbol: form.variable_symbol,
        constant_symbol: form.constant_symbol,
        specific_symbol: form.specific_symbol,
        issue_date: form.issue_date,
        delivery_date: form.delivery_date,
        due_date: form.due_date,
        currency: form.currency,
        note_above_lines: form.note_above_lines,
        note_footer: form.note_footer,
        internal_note: form.internal_note,
        pdf_locale: form.pdf_locale,
        pdf_bank_qr: form.pdf_bank_qr === 'auto' ? null : form.pdf_bank_qr,
        pdf_show_signature: form.pdf_show_signature,
        pdf_show_payment_info: form.pdf_show_payment_info,
        payment_bank_enabled: p.payment_bank_enabled,
        payment_btc_enabled: p.payment_btc_enabled,
        efaktura_excluded: seriesProfile.value.efakturaExcluded,
        discount_percent: p.discount_percent,
        amount_paid: amountPaid.value,
        subtotal: storedDocument?.subtotal ?? totals?.subtotal,
        tax_total: storedDocument?.tax_total ?? totals?.taxTotal,
        total: storedDocument?.total ?? totals?.total,
        lines: storedDocument?.lines ?? totals?.lineTotals.map(line_total => ({ line_total })),
      },
      p.lines,
      {
        storeId: p.store_id || null,
        evoluDocumentId: documentId.value || null,
        btcpayCheckoutLink: signed ? null : (localBtcpayCheckoutLink.value || null),
      },
    );
  }

  /**
   * View-time lookup ONLY: shows an existing still-payable checkout link.
   * A BTCPay invoice is never minted by merely opening the invoice - that
   * used to create a stray "New" BTCPay invoice per view (production
   * 2026-07-14). Minting happens in createLocalBtcpayCheckout (button).
   */
  async function loadLocalBtcpayCheckout() {
    const generation = ++localBtcpayGeneration;
    localBtcpayCheckoutLink.value = '';
    localBtcpayInvoiceId.value = '';
    localBtcpayIntent.value = null;
    stopLocalBtcpayPolling();
    if (!localFirst || !documentId.value || !auth.user) return;
    if (
      !form.payment_btc_enabled
      || !form.store_id
      || documentStatus.value === 'draft'
      || documentStatus.value === 'paid'
      || documentStatus.value === 'cancelled'
    ) {
      return;
    }

    localBtcpayCheckoutLoading.value = true;
    const context = localCheckoutContext();
    const docId = documentId.value;
    try {
      const intent = await fetchEphemeralPaymentLinkStatus(docId);
      if (!localCheckoutCurrent(context, generation)) return;
      localBtcpayIntent.value = intent;
      if (intent) {
        if (intent.state === 'revoked') error.value = t('invoicing.local_first_btcpay_link_revoked');
        localBtcpayCheckoutLink.value = intent.payment_link || '';
        localBtcpayInvoiceId.value = intent.btcpay_invoice_id || '';
        startLocalBtcpayPolling();
        return;
      }
      const result = await fetchExistingEphemeralBtcpayCheckout(
        buildCurrentEphemeralSnapshot(),
        form.store_id,
        docId,
      );
      if (!localCheckoutCurrent(context, generation)) return;
      localBtcpayCheckoutLink.value = result?.checkout_link || '';
      localBtcpayInvoiceId.value = result?.btcpay_invoice_id || '';
      startLocalBtcpayPolling();
    } catch {
      if (!localCheckoutCurrent(context, generation)) return;
      // No existing checkout is a normal state - the create button handles it.
      localBtcpayCheckoutLink.value = '';
      localBtcpayInvoiceId.value = '';
      // A temporary lookup failure must not strand this mounted detail page.
      // Document-only discovery can recover without creating a checkout.
      startLocalBtcpayPolling();
    } finally {
      if (localCheckoutOwnsGeneration(generation)) localBtcpayCheckoutLoading.value = false;
    }
  }

  /** Explicit user action: create (or reuse server-side) the checkout link. */
  async function createLocalBtcpayCheckout() {
    if (!localFirst || !documentId.value || !auth.user) return;
    if (!form.payment_btc_enabled || !form.store_id) return;
    const generation = ++localBtcpayGeneration;
    const context = localCheckoutContext();
    const docId = documentId.value;

    localBtcpayCheckoutLoading.value = true;
    error.value = '';
    try {
      const bridgeCompanyId = await resolveEphemeralBridgeCompanyId();
      if (!localCheckoutCurrent(context, generation)) return;
      const intent = await fetchEphemeralPaymentLinkStatus(docId);
      if (!localCheckoutCurrent(context, generation)) return;
      const result = await fetchEphemeralBtcpayCheckout(
        buildCurrentEphemeralSnapshot(),
        form.store_id,
        docId,
        bridgeCompanyId,
        intent && (intent.state === 'revoked' || (intent.state === 'paid' && intent.payment_method === 'external'))
          ? intent.version : undefined,
      );
      if (!localCheckoutCurrent(context, generation)) return;
      localBtcpayIntent.value = null;
      localBtcpayCheckoutLink.value = result.checkout_link || '';
      localBtcpayInvoiceId.value = result.btcpay_invoice_id || '';
      if (localBtcpayInvoiceId.value) {
        startLocalBtcpayPolling();
      } else if (!localBtcpayCheckoutLink.value) {
        error.value = t('invoicing.local_first_btcpay_checkout_missing');
      }
    } catch (e: unknown) {
      if (!localCheckoutCurrent(context, generation)) return;
      localBtcpayCheckoutLink.value = '';
      localBtcpayInvoiceId.value = '';
      error.value = extractError(e);
    } finally {
      if (localCheckoutOwnsGeneration(generation)) localBtcpayCheckoutLoading.value = false;
    }
  }

  function localCheckoutContext(): string {
    return JSON.stringify([auth.user?.id, companyId.value, documentId.value, form.store_id,
      form.payment_btc_enabled, form.currency, documentStatus.value, amountPaid.value]);
  }

  function localCheckoutCurrent(context: string, generation: number): boolean {
    return localCheckoutOwnsGeneration(generation) && context === localCheckoutContext();
  }

  function localCheckoutOwnsGeneration(generation: number): boolean {
    return !disposed && generation === localBtcpayGeneration;
  }

  function stopLocalBtcpayPolling() {
    if (localBtcpayPollTimer) {
      clearInterval(localBtcpayPollTimer);
      localBtcpayPollTimer = null;
    }
  }

  async function syncEphemeralBtcpayPayment(): Promise<boolean> {
    if (!local || !documentId.value || !auth.user || localBtcpaySyncing) return false;
    if (documentStatus.value === 'paid') {
      stopLocalBtcpayPolling();
      return true;
    }
    const docId = documentId.value;
    const context = localCheckoutContext();
    const generation = localBtcpayGeneration;
    localBtcpaySyncing = true;
    try {
      const owner = await local.evolu.appOwner;
      if (!localCheckoutCurrent(context, generation)) return false;
      const intent = await fetchEphemeralPaymentLinkStatus(docId);
      if (!localCheckoutCurrent(context, generation)) return false;
      if (intent) {
        localBtcpayIntent.value = intent;
        localBtcpayCheckoutLink.value = intent.payment_link || '';
        localBtcpayInvoiceId.value = intent.btcpay_invoice_id || '';
        if (intent.state !== 'paid' || intent.payment_method !== 'btcpay') {
          if (intent.state === 'revoked') error.value = t('invoicing.local_first_btcpay_link_revoked');
          if (intent.state === 'revoked' || intent.state === 'paid') stopLocalBtcpayPolling();
          return false;
        }
      } else {
        // Historical checkout rows do not prove the current amount/currency
        // or fresh provider settlement. Keep discovery without settling them.
        return false;
      }
      await local.refreshAll();
      if (!localCheckoutCurrent(context, generation)) return false;
      const currentOwner = await local.evolu.appOwner;
      if (!localCheckoutCurrent(context, generation) || currentOwner.id !== owner.id) return false;
      const matches = toAppRows<EvoluDocumentRow & { ownerId?: string }>(local.evolu.getQueryRows(allDocumentsQuery))
        .filter(row => row.id === docId);
      if (matches.length !== 1) return false;
      const live = matches[0];
      if (live.companyId !== companyId.value || !canReconcilePaymentIntentOwner(live, owner.id)) return false;
      const companies = toAppRows<{ id: string; ownerId?: string }>(local.companyRows.value)
        .filter(row => row.id === live.companyId && row.ownerId === live.ownerId);
      if (companies.length !== 1) return false;
      if (live.status !== 'issued' || live.paymentBtcEnabled !== 1
        || (live.documentType !== 'invoice' && live.documentType !== 'proforma')
        || !paymentIntentMatchesOutstanding(intent, live)) return false;
      const marked = markLocalDocumentPaid(
        scopedEvolu(local.evolu, live.ownerId as OwnerId),
        docId as DocumentId,
        toAppRows<EvoluDocumentRow>(local.evolu.getQueryRows(allDocumentsQuery)),
        "btcpay",
      );
      if (!marked.ok) return false;
      await local.refreshAll();
      if (!localCheckoutCurrent(context, generation)) return false;
      const apiDoc = local.documentApi(docId as DocumentId);
      if (apiDoc) await applyDocument(apiDoc);
      stopLocalBtcpayPolling();
      success.value = t('invoicing.local_first_btcpay_paid_synced');
      return true;
    } catch {
      return false;
    } finally {
      localBtcpaySyncing = false;
    }
  }

  function startLocalBtcpayPolling() {
    stopLocalBtcpayPolling();
    const intent = localBtcpayIntent.value;
    if (!localFirst || !auth.user || !form.payment_btc_enabled || !form.store_id
      || documentStatus.value === 'paid' || documentStatus.value === 'cancelled'
      || intent?.state === 'revoked' || (intent?.state === 'paid' && intent.payment_method !== 'btcpay')) {
      return;
    }
    void syncEphemeralBtcpayPayment();
    localBtcpayPollTimer = setInterval(() => {
      void syncEphemeralBtcpayPayment();
    }, 15000);
  }

  onUnmounted(() => {
    disposed = true;
    localBtcpayGeneration++;
    stopLocalBtcpayPolling();
  });

  async function loadHistory() {
    if (!documentId.value) return;
    if (local) {
      await local.evolu.loadQuery(allDocumentEventsQuery);
      const events = local.documentEventRows.value.filter(
        (event) => event.documentId === documentId.value,
      );
      history.value = documentHistoryFromEvents(events);
      return;
    }
    history.value = await invoicingApi.documents.history<DocumentHistoryEntry>(companyId.value, documentId.value);
  }

  async function loadNeighbors() {
    if (local) {
      await local.refreshAll();
      // Previous / next must not lead to a document this member is not shown.
      neighborIds.value = toAppRows<import('../evolu/documentMap').EvoluDocumentRow>(local.documentRows.value)
        .filter(
          (d) =>
            d.companyId === companyId.value
            && d.documentType === documentType.value
            && !isHiddenFromThisMember(d),
        )
        .map((d) => d.id);
      return;
    }
    const docs = await invoicingApi.documents.list<{ id: string }>(companyId.value, {
      type: documentType.value,
      per_page: 100,
    });
    neighborIds.value = docs.map((d) => d.id);
  }

  function goNeighbor(delta: number, routeName: string) {
    const idx = neighborIndex.value + delta;
    if (idx < 0 || idx >= neighborIds.value.length) return;
    router.push({
      name: routeName,
      params: { companyId: companyId.value, documentId: neighborIds.value[idx] },
    });
  }

  function contactShowTo(contactId: string) {
    return {
      name: 'invoicing-contact-show',
      params: { companyId: companyId.value, contactId },
    };
  }

  function contactEditTo(contactId: string) {
    return {
      name: 'invoicing-contact-edit',
      params: { companyId: companyId.value, contactId },
    };
  }

  function contactNewTo() {
    return { name: 'invoicing-contact-new', params: { companyId: companyId.value } };
  }

  function formatContactAddress(c: {
    street?: string | null;
    postal_code?: string | null;
    city?: string | null;
    country?: string | null;
  }) {
    const parts = [
      [c.street, c.postal_code, c.city].filter(Boolean).join(', '),
      c.country,
    ].filter(Boolean);
    return parts.join(', ') || '';
  }

  function localTaxHelpers() {
    return local!.saveOptions(
      defaultVat.value,
      () => lineTaxApplies(),
      (line) =>
        lineTaxRate({
          name: line.name,
          description: line.description || '',
          quantity: line.quantity,
          unit: line.unit,
          unit_price: line.unit_price,
          line_discount_percent: line.line_discount_percent,
          tax_rate: line.tax_rate,
          company_stock_item_id: line.company_stock_item_id,
          company_warehouse_id: line.company_warehouse_id,
          stock_quantity_hint: null,
          stock_quantities_by_warehouse: {},
          warehouse_deduct_on_issue: null,
        }),
    );
  }

  type DocumentCommit = { id: DocumentId; completed: Promise<'confirmed' | 'missing' | 'unknown'> };
  const pendingDocumentCommits = new Map<DocumentId, DocumentCommit>();

  async function waitForDocumentCommit(pending: DocumentCommit) {
    const result = await withTimeout(pending.completed, 10_000, 'document_save_unconfirmed');
    // After a rollback the subscribed editor rows can still contain pre-COMMIT
    // patches. A page reload discards them before the next replacement write.
    if (result === 'missing') throw new Error('document_save_missing');
    if (result !== 'confirmed') throw new Error('document_save_unconfirmed');
    if (pendingDocumentCommits.get(pending.id) === pending) pendingDocumentCommits.delete(pending.id);
  }

  let unpromotedDraft: { editor: ReturnType<typeof captureDocumentSubmission>; id: DocumentId } | null = null;

  async function openCreatedDraft(submission: ReturnType<typeof captureDocumentSubmission>, id: DocumentId) {
    const edit = { name: documentRoutes.value.edit, params: { companyId: submission.companyId, documentId: id } };
    const promotion = { from: router.currentRoute.value, path: router.resolve(edit).fullPath };
    draftPromotion = promotion;
    try {
      const failure = await router.replace(edit);
      if (!submission.isCurrent()) return false;
      if (failure || router.currentRoute.value !== promotedRoute) throw new Error('document_save_unconfirmed');
      unpromotedDraft = null;
      return true;
    } finally {
      if (draftPromotion === promotion) draftPromotion = null;
    }
  }

  async function saveLocalDocumentFlow(submission: ReturnType<typeof captureDocumentSubmission>) {
    if (!local || !submission.isCurrent() || !editorReady.value) return null;
    let targetId = submission.documentId;
    if (!targetId && unpromotedDraft?.editor.isCurrent()) {
      targetId = unpromotedDraft.id;
      if (!await openCreatedDraft(submission, targetId) || !submission.isCurrent()) return null;
    }
    // After an uncertain commit, avoid inserting replacement lines until the
    // same document's earlier write is acknowledged and its rows can be read.
    const previousCommit = targetId && pendingDocumentCommits.get(targetId);
    if (previousCommit) {
      await waitForDocumentCommit(previousCommit);
      if (!submission.isCurrent()) return null;
    }
    await local.refreshAll();
    if (!submission.isCurrent()) return null;
    if (company.value?.id !== submission.companyId || (targetId && existingLocalDocument(targetId)?.companyId !== submission.companyId)) {
      throw new Error('company');
    }
    const p = payload() as DocumentSavePayload;
    const isNewDocument = !targetId;
    const wasDraft = isNewDocument || documentStatus.value === 'draft';
    let onComplete!: (lineId: DocumentLineId) => void;
    const receipt = new Promise<DocumentLineId>(resolve => { onComplete = resolve; });
    const saveResult = local.saveLocalDocument(
      local.evolu,
      submission.companyId,
      p,
      {
        ...localSaveOptions(targetId),
        onComplete,
      },
    );
    if (!saveResult.ok) {
      throw new Error(typeof saveResult.error === 'string' ? saveResult.error : 'validation');
    }
    const docId = saveResult.value.id;
    // Evolu posts onComplete before SQLite COMMIT. A private query for one
    // freshly inserted line runs in the worker after COMMIT, including on an
    // edit where the document's existing ID would also match after rollback.
    const completed = receipt.then(async lineId => {
      const query = local.evolu.createQuery(db => db.selectFrom('documentLine').select('id')
        .where('id', '=', lineId).where('documentId', '=', docId));
      const rows = await local.evolu.loadQuery(query);
      return rows.some(row => row.id === lineId) ? 'confirmed' as const : 'missing' as const;
    }).catch(() => 'unknown' as const);
    const pending = { id: docId, completed };
    pendingDocumentCommits.set(docId, pending);
    if (isNewDocument) {
      unpromotedDraft = { editor: submission, id: docId };
      if (!await openCreatedDraft(submission, docId) || !submission.isCurrent()) return null;
    }
    await waitForDocumentCommit(pending);
    if (!submission.isCurrent()) return null;
    if (isNewDocument) {
      await local.refreshAll();
      if (!submission.isCurrent()) return null;
    }
    if (wasDraft) {
      const companyRow = toAppRows<import('../evolu/companyMap').EvoluCompanyRow>(
        local.companyRows.value,
      ).find((c) => c.id === submission.companyId);
      if (!companyRow) throw new Error('company');
      // DE § 14 UStG: above the 250 EUR Kleinbetrag limit the buyer's full
      // name and address are mandatory - block the issue with an
      // actionable message instead of producing a non-compliant invoice.
      if (
        deFullInvoiceBuyerMissing({
          documentType: documentType.value,
          jurisdiction: companyRow.jurisdiction,
          currency: form.currency,
          totalGross: previewTotals.value.total,
          buyer: selectedContact.value,
        })
      ) {
        throw new Error(t('invoicing.de_full_invoice_buyer_required'));
      }
      const issueResult = await local.issueLocalDocumentAsync(
        local.evolu,
        docId as DocumentId,
        companyRow,
      );
      if (!submission.isCurrent()) return null;
      if (!issueResult.ok) {
        if (issueResult.error === 'issue_requires_online') {
          return { id: docId, outcome: 'draft_saved_offline' } as const;
        }
        throw new Error(typeof issueResult.error === 'string' ? issueResult.error : 'issue');
      }
      await local.refreshAll();
      if (!submission.isCurrent()) return null;
      const apiDoc = local.documentApi(docId as DocumentId);
      if (apiDoc) await applyDocument(apiDoc);
      if (!submission.isCurrent()) return null;
    }
    await refreshFrozenIssuedContent();
    return { id: docId, outcome: 'saved' } as const;
  }

  async function persistLocalPdfOptions(): Promise<void> {
    if (!local || !documentId.value || isLocked.value) return;
    await local.refreshAll();
    local.saveLocalDocument(local.evolu, companyId.value as CompanyId, payload() as DocumentSavePayload, {
      ...localSaveOptions(),
    });
  }

  return {
    t,
    locale,
    router,
    route,
    localFirst,
    local,
    seriesProfile,
    isBitcoinDocument,
    bitcoinSeries,
    bitcoinDocumentAvailable,
    bitcoinDocumentSetup,
    bitcoinPrefill,
    setBitcoinDocument,
    applyContactBitcoinPreference,
    companyId,
    documentId,
    saving,
    error,
    companyLimitBlocked,
    success,
    documentStatus,
    documentNumber,
    nextNumberPreview,
    displayDocumentNumber,
    loadNextNumberPreview,
    initNewDraft,
    paidAt,
    paidPaymentMethod,
    amountPaid,
    bankMatch,
    company,
    contacts,
    linkedStores,
    history,
    neighborIds,
    tagsInput,
    isIssued,
    isLocked,
    canUpdate,
    canDelete,
    canCancel,
    canUnmarkPaid,
    defaultVat,
    isUsCompany,
    usesStripeUsTax,
    form,
    selectedContact,
    previewContact,
    neighborIndex,
    pdfUrl,
    btcPayUrl,
    localBtcpayCheckoutLoading,
    loadLocalBtcpayCheckout,
    createLocalBtcpayCheckout,
    paymentToken,
    documentType,
    documentKind,
    documentRoutes,
    isProforma,
    isQuote,
    isCreditNote,
    quoteStatus,
    resolvedQuoteStatus,
    sourceDocument,
    finalInvoice,
    previewForm,
    previewTotals,
    showLineTaxColumn,
    calcTotals,
    lineTotalDisplay,
    newLine,
    payload,
    extractError,
    applyDocument,
    warehouses,
    defaultWarehouseIdValue,
    loadCompanyAndContacts,
    reloadDocument,
    loadHistory,
    loadNeighbors,
    goNeighbor,
    contactShowTo,
    contactEditTo,
    contactNewTo,
    formatContactAddress,
    saveLocalDocumentFlow,
    captureDocumentSubmission,
    editorRevision,
    editorReady,
    persistLocalPdfOptions,
    persistLocalDraftBeforeIssue,
    buildCurrentEphemeralSnapshot,
    localTaxHelpers,
    payloadFromApiDocument,
  };
}

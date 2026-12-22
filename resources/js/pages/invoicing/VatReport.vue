<template>
  <InvoicingPageShell
    content-class="pb-8"
    :title="t('invoicing.vat_report_title')"
    :subtitle="t('invoicing.vat_report_subtitle')"
  >
    <template #header>
      <InvoicingAppHeader :show-filter-bar="false" />
    </template>

    <template #actions>
      <label class="flex flex-col gap-1 text-xs invoicing-muted">
        <span>{{ t("invoicing.vat_report_period") }}</span>
        <select v-model="periodPreset" class="invoicing-sf-input min-w-[180px]">
          <option v-for="opt in periodOptions" :key="opt.value" :value="opt.value">
            {{ t(opt.labelKey) }}
          </option>
        </select>
      </label>
      <label v-if="hasBitcoinSeries" class="flex flex-col gap-1 text-xs invoicing-muted">
        <span>{{ t("invoicing.vat_report_series") }}</span>
        <select v-model="seriesScope" class="invoicing-sf-input min-w-[180px]" data-testid="vat-report-series">
          <option value="ordinary">{{ t("invoicing.vat_report_series_ordinary") }}</option>
          <option value="bitcoin">{{ t("invoicing.vat_report_series_bitcoin") }}</option>
          <option value="all">{{ t("invoicing.vat_report_series_all") }}</option>
        </select>
      </label>
      <button
        type="button"
        class="invoicing-btn-secondary self-end"
        :disabled="isEmpty"
        @click="exportCsv"
      >
        {{ t("invoicing.vat_report_export_csv") }}
      </button>
      <button
        type="button"
        class="invoicing-btn-secondary self-end"
        :disabled="isEmpty"
        @click="printReport"
      >
        {{ t("invoicing.vat_report_print") }}
      </button>
    </template>

    <!-- The narrowed default view says so on screen. The CSV name and the
         printed heading name only the Bitcoin view (owner decision pending). -->
    <p
      v-if="!loading && !loadError && seriesScope === 'ordinary' && summary.leftOutDocuments > 0"
      class="mb-4 text-xs text-amber-700"
      data-testid="vat-report-left-out"
    >
      {{ t("invoicing.vat_report_series_left_out", { count: summary.leftOutDocuments }) }}
    </p>

    <div v-if="loading" class="py-16 text-center invoicing-muted">
      {{ t("common.loading") }}
    </div>

    <div
      v-else-if="loadError"
      class="rounded-lg border border-amber-300 bg-amber-50 px-4 py-8 text-center"
    >
      <p class="text-sm font-medium text-amber-950">
        {{ t("invoicing.local_db_load_failed_title") }}
      </p>
      <p class="mt-2 max-w-md mx-auto text-sm text-amber-900">
        {{ t("invoicing.local_db_load_failed_detail") }}
      </p>
      <button type="button" class="invoicing-btn-primary mt-4" @click="retry">
        {{ t("invoicing.local_db_retry") }}
      </button>
    </div>

    <div v-else-if="isEmpty" class="invoicing-card invoicing-card-pad text-center text-gray-600">
      {{ t("invoicing.vat_report_empty") }}
    </div>

    <div v-else class="space-y-6">
      <section
        v-for="currency in summary.byCurrency"
        :key="currency.currency"
        class="invoicing-card overflow-hidden"
      >
        <div
          class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 bg-gray-50 px-5 py-4"
        >
          <h2 class="text-lg font-semibold text-gray-900">{{ currency.currency }}</h2>
          <dl class="flex flex-wrap gap-x-6 gap-y-1 text-sm">
            <div class="flex gap-2">
              <dt class="text-gray-500">{{ t("invoicing.vat_report_documents") }}:</dt>
              <dd class="text-gray-900">{{ currency.documentCount }}</dd>
            </div>
            <div class="flex gap-2">
              <dt class="text-gray-500">{{ t("invoicing.vat_report_turnover") }}:</dt>
              <dd class="font-semibold text-gray-900">{{ money(currency.turnover) }}</dd>
            </div>
          </dl>
        </div>
        <div class="overflow-x-auto">
          <table class="invoice-table w-full text-sm text-left">
            <thead
              class="bg-gray-50 text-gray-600 text-xs uppercase tracking-wide border-b border-gray-200"
            >
              <tr>
                <th class="px-5 py-3">{{ t("invoicing.vat_report_col_rate") }}</th>
                <th class="px-5 py-3 text-right">{{ t("invoicing.vat_report_col_base") }}</th>
                <th class="px-5 py-3 text-right">{{ t("invoicing.vat_report_col_vat") }}</th>
                <th class="px-5 py-3 text-right">{{ t("invoicing.vat_report_col_gross") }}</th>
              </tr>
            </thead>
            <tbody>
              <tr
                v-for="bucket in currency.byRate"
                :key="bucket.rate"
                class="border-b border-gray-100 text-gray-700"
              >
                <td class="px-5 py-2">{{ bucket.rate }}%</td>
                <td class="px-5 py-2 text-right">{{ money(bucket.base) }}</td>
                <td class="px-5 py-2 text-right">{{ money(bucket.vat) }}</td>
                <td class="px-5 py-2 text-right">{{ money(bucket.gross) }}</td>
              </tr>
              <tr class="border-t border-gray-300 font-semibold text-gray-900">
                <td class="px-5 py-2">{{ t("invoicing.vat_report_total") }}</td>
                <td class="px-5 py-2 text-right">{{ money(currency.base) }}</td>
                <td class="px-5 py-2 text-right">{{ money(currency.vat) }}</td>
                <td class="px-5 py-2 text-right">{{ money(currency.turnover) }}</td>
              </tr>
            </tbody>
          </table>
        </div>
      </section>
    </div>
  </InvoicingPageShell>
</template>

<script setup lang="ts">
import { computed, ref } from "vue";
import { useRoute } from "vue-router";
import { useI18n } from "vue-i18n";
import InvoicingPageShell from "../../components/invoicing/InvoicingPageShell.vue";
import InvoicingAppHeader from "../../components/invoicing/InvoicingAppHeader.vue";
import { useVatReport, type VatReportSeriesScope } from "../../composables/useVatReport";
import { vatSummaryCsvBlob } from "../../evolu/vatReport";
import { downloadCsvBlob } from "../../evolu/documentBulkLocal";
import type { IssuePeriodPreset } from "../../composables/useInvoicingIssuePeriod";

const { t, locale } = useI18n();
const route = useRoute();
const companyId = computed(() => route.params.companyId as string);

// Owner decision: the report starts without the Bitcoin series. Only this
// page narrows - the VAT-registration limit keeps measuring all turnover.
const seriesScope = ref<VatReportSeriesScope>("ordinary");
const { loading, loadError, period, summary, hasBitcoinSeries, retry } = useVatReport(companyId, { seriesScope });

const periodOptions: { value: IssuePeriodPreset; labelKey: string }[] = [
  { value: "this_month", labelKey: "invoicing.period_this_month" },
  { value: "last_month", labelKey: "invoicing.period_last_month" },
  { value: "this_quarter", labelKey: "invoicing.period_this_quarter" },
  { value: "last_quarter", labelKey: "invoicing.period_last_quarter" },
  { value: "this_year", labelKey: "invoicing.period_this_year" },
  { value: "last_year", labelKey: "invoicing.period_last_year" },
];

const periodPreset = computed<IssuePeriodPreset>({
  get: () => period.value.preset,
  set: (value) => {
    period.value = { ...period.value, preset: value };
  },
});

const isEmpty = computed(() => summary.value.byCurrency.length === 0);

function money(value: number): string {
  return value.toLocaleString(locale.value, {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });
}

function exportCsv(): void {
  const scope = seriesScope.value === "bitcoin" ? "-bitcoin" : "";
  const filename = `vat-report${scope}-${summary.value.from}_${summary.value.to}.csv`;
  downloadCsvBlob(vatSummaryCsvBlob(summary.value), filename);
}

/**
 * Print just the report by rendering a self-contained HTML document into a
 * hidden iframe - keeps the app chrome out of the PDF, works offline, and
 * leaks no global print CSS into the rest of the SPA.
 */
function printReport(): void {
  const escapeHtml = (value: string | number): string =>
    String(value).replace(/[&<>"]/g, (ch) =>
      ch === "&" ? "&amp;" : ch === "<" ? "&lt;" : ch === ">" ? "&gt;" : "&quot;",
    );
  const scopeTitle = seriesScope.value === "bitcoin" ? ` - ${t("invoicing.vat_report_series_bitcoin")}` : "";
  const title = `${t("invoicing.vat_report_title")} ${summary.value.from} - ${summary.value.to}${scopeTitle}`;
  const sections = summary.value.byCurrency
    .map((currency) => {
      const rows = currency.byRate
        .map(
          (bucket) =>
            `<tr><td>${bucket.rate}%</td><td class="r">${money(bucket.base)}</td><td class="r">${money(bucket.vat)}</td><td class="r">${money(bucket.gross)}</td></tr>`,
        )
        .join("");
      return `<h2>${escapeHtml(currency.currency)}</h2><table><thead><tr><th>${escapeHtml(t("invoicing.vat_report_col_rate"))}</th><th class="r">${escapeHtml(t("invoicing.vat_report_col_base"))}</th><th class="r">${escapeHtml(t("invoicing.vat_report_col_vat"))}</th><th class="r">${escapeHtml(t("invoicing.vat_report_col_gross"))}</th></tr></thead><tbody>${rows}<tr class="total"><td>${escapeHtml(t("invoicing.vat_report_total"))}</td><td class="r">${money(currency.base)}</td><td class="r">${money(currency.vat)}</td><td class="r">${money(currency.turnover)}</td></tr></tbody></table>`;
    })
    .join("");
  const doc = `<!doctype html><html><head><meta charset="utf-8"><title>${escapeHtml(title)}</title><style>body{font-family:system-ui,sans-serif;color:#111;margin:24px}h1{font-size:18px}h2{font-size:14px;margin-top:20px}table{border-collapse:collapse;width:100%;margin-top:6px}th,td{border:1px solid #ccc;padding:6px 10px;font-size:12px}.r{text-align:right}.total{font-weight:700}</style></head><body><h1>${escapeHtml(title)}</h1>${sections}</body></html>`;

  const iframe = document.createElement("iframe");
  iframe.style.position = "fixed";
  iframe.style.right = "0";
  iframe.style.bottom = "0";
  iframe.style.width = "0";
  iframe.style.height = "0";
  iframe.style.border = "0";
  document.body.appendChild(iframe);
  const frameDoc = iframe.contentWindow?.document;
  if (!frameDoc) {
    iframe.remove();
    return;
  }
  frameDoc.open();
  frameDoc.write(doc);
  frameDoc.close();
  const win = iframe.contentWindow;
  const cleanup = () => window.setTimeout(() => iframe.remove(), 500);
  if (win) {
    // Keep the iframe until printing finishes; onafterprint drives cleanup.
    win.focus();
    win.onafterprint = cleanup;
    win.print();
  } else {
    cleanup();
  }
}
</script>

import { computed, ref, type Ref } from 'vue';
import { useQuery } from '@evolu/vue';
import {
    allDocumentLinesQuery,
    allDocumentsQuery,
    allNumberSeriesQuery,
    useInvoicingEvolu,
} from '@/evolu/client';
import { toAppRows } from '@/evolu/queryLoad';
import type { EvoluDocumentLineRow, EvoluDocumentRow } from '@/evolu/documentMap';
import { BITCOIN_SERIES_PURPOSE, resolveDocumentSeriesProfile } from '@/evolu/documentSeriesProfile';
import type { EvoluNumberSeriesRow } from '@/evolu/numberSeriesMap';
import type { CompanyId } from '@/evolu/schema';
import { hidesSeriesExcludedDocuments } from '@/evolu/seriesDocumentVisibility';
import {
    type IssuePeriodState,
    resolveIssuePeriodRange,
} from '@/composables/useInvoicingIssuePeriod';
import { buildVatSummary, type VatSummary } from '@/evolu/vatReport';

/** Open-ended bounds so a missing range edge never excludes documents. */
const MIN_DATE = '0000-01-01';
const MAX_DATE = '9999-12-31';

/**
 * Which documents the report covers, by number series:
 * - "all": every document (the default - the VAT-registration limit and its
 *   alerts always measure the whole turnover),
 * - "ordinary": without documents kept out by their series (Bitcoin series,
 *   credit notes of Bitcoin invoices, a series this device does not know yet),
 * - "bitcoin": only those documents.
 * Same rule as e-faktura and the accountant package (documentSeriesProfile).
 */
export type VatReportSeriesScope = 'all' | 'ordinary' | 'bitcoin';

/**
 * Local-first VAT summary for one company over a selectable issue period.
 * Loads documents + lines from Evolu once and recomputes the summary
 * reactively as the period changes (see evolu/vatReport for the maths).
 */
export function useVatReport(companyId: Ref<string>, options: { seriesScope?: Ref<VatReportSeriesScope> } = {}) {
    const evolu = useInvoicingEvolu();
    const loading = ref(true);
    const loadError = ref(false);

    const documentRows = useQuery(allDocumentsQuery, { promise: evolu.loadQuery(allDocumentsQuery) });
    const lineRows = useQuery(allDocumentLinesQuery, { promise: evolu.loadQuery(allDocumentLinesQuery) });
    const seriesRows = useQuery(allNumberSeriesQuery, { promise: evolu.loadQuery(allNumberSeriesQuery) });

    async function load(): Promise<void> {
        loading.value = true;
        loadError.value = false;
        try {
            await Promise.all([
                evolu.loadQuery(allDocumentsQuery),
                evolu.loadQuery(allDocumentLinesQuery),
                evolu.loadQuery(allNumberSeriesQuery),
            ]);
        } catch (error) {
            // Surface through the invoicing local_db_load_failed_* UI pattern.
            loadError.value = true;
            console.error('Failed to load VAT report data', error);
        } finally {
            loading.value = false;
        }
    }

    void load();

    // VAT is filed per calendar period; default to the current year.
    const period = ref<IssuePeriodState>({
        preset: 'this_year',
        customFrom: '',
        customTo: '',
    });

    const seriesExcludedHidden = computed(() => hidesSeriesExcludedDocuments(companyId.value));

    const summary = computed<VatSummary>(() => {
        const range = resolveIssuePeriodRange(period.value);
        const from = range.from ?? MIN_DATE;
        const to = range.to ?? MAX_DATE;

        const companyDocuments = toAppRows<EvoluDocumentRow>(
            documentRows.value.filter((row) => row.companyId === (companyId.value as CompanyId)),
        );
        const documentIds = new Set<string>(companyDocuments.map((doc) => doc.id));
        const companyLines = toAppRows<EvoluDocumentLineRow>(lineRows.value).filter((row) =>
            documentIds.has(row.documentId),
        );

        // Accountant of a shared company: always the view without these
        // documents, also for the limit alert, and without the count of what
        // was left out (owner decision - seriesDocumentVisibility.ts).
        const scope = seriesExcludedHidden.value ? 'ordinary' : options.seriesScope?.value ?? 'all';
        if (scope === 'all') return buildVatSummary(companyDocuments, companyLines, { from, to });

        const series = toAppRows<EvoluNumberSeriesRow>(seriesRows.value);
        const wantSeriesExcluded = scope === 'bitcoin';
        const narrowed = buildVatSummary(companyDocuments, companyLines, { from, to }, {
            include: (doc) =>
                resolveDocumentSeriesProfile(doc, series, companyDocuments).efakturaExcluded === wantSeriesExcluded,
        });
        return seriesExcludedHidden.value ? { ...narrowed, leftOutDocuments: 0 } : narrowed;
    });

    /** The view by series is offered only to a company that has a Bitcoin series. */
    const hasBitcoinSeries = computed(() =>
        !seriesExcludedHidden.value && seriesRows.value.some(
            (row) => row.companyId === (companyId.value as CompanyId) && row.purpose === BITCOIN_SERIES_PURPOSE,
        ),
    );

    return { loading, loadError, period, summary, hasBitcoinSeries, retry: load };
}

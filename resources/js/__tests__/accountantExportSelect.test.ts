import { describe, expect, it } from 'vitest';
import {
    ACCOUNTANT_EXPORT_MAX_DOCUMENTS_PER_BATCH,
    attachmentDecodedBytes,
    buildExpensePayload,
    partitionIssuedDocumentsForExport,
    planAccountantExport,
    selectExpensesForExport,
    selectIssuedDocumentsForExport,
} from '../evolu/accountantExportSelect';
import type { ExportSeriesRow } from '../evolu/accountantExportSelect';
import type { EvoluDocumentRow } from '../evolu/documentMap';
import type { EvoluExpenseRow } from '../evolu/expenseMap';
import type { EvoluExpenseAttachmentRow } from '../evolu/expenseAttachmentCrud';
import type { CompanyId, DocumentId, DocumentType, ExpenseAttachmentId, ExpenseId, NumberSeriesId } from '../evolu/schema';

const COMPANY = 'company-1';

function doc(partial: Omit<Partial<EvoluDocumentRow>, 'id'> & { id: string }): EvoluDocumentRow {
    return {
        companyId: COMPANY as CompanyId,
        contactId: null,
        documentType: 'invoice' as DocumentType,
        status: 'issued',
        quoteStatus: null,
        title: 'Doc',
        number: '2026001',
        sourceDocumentId: null,
        issueDate: '2026-03-15',
        deliveryDate: null,
        dueDate: null,
        variableSymbol: null,
        constantSymbol: null,
        specificSymbol: null,
        currency: 'EUR',
        subtotal: null,
        taxTotal: null,
        discountPercent: null,
        total: null,
        noteAboveLines: null,
        noteFooter: null,
        internalNote: null,
        pdfLocale: null,
        pdfBankQr: null,
        pdfShowSignature: null,
        pdfShowPaymentInfo: null,
        paymentBankEnabled: null,
        paymentBtcEnabled: null,
        storeId: null,
        tagsJson: null,
        paidAt: null,
        amountPaid: null,
        emailSentAt: null,
        ...partial,
        id: partial.id as DocumentId,
    };
}

function expense(partial: Omit<Partial<EvoluExpenseRow>, 'id'> & { id: string }): EvoluExpenseRow {
    return {
        companyId: COMPANY as CompanyId,
        status: 'recorded',
        internalNumber: 'EXP1',
        externalNumber: 'IN-1',
        title: 'Supplier',
        variableSymbol: null,
        constantSymbol: null,
        specificSymbol: null,
        issueDate: '2026-03-02',
        deliveryDate: null,
        dueDate: null,
        paidAt: null,
        cancelledAt: null,
        total: '88.50',
        currency: 'EUR',
        internalNote: null,
        ...partial,
        id: partial.id as ExpenseId,
    };
}

function attachment(partial: Omit<Partial<EvoluExpenseAttachmentRow>, 'id' | 'expenseId'> & { id: string; expenseId: string }): EvoluExpenseAttachmentRow {
    return {
        originalFilename: 'faktura.pdf',
        mimeType: 'application/pdf',
        sizeBytes: null,
        contentBase64: btoa('%PDF-1.4 fake'),
        ...partial,
        id: partial.id as ExpenseAttachmentId,
        expenseId: partial.expenseId as ExpenseId,
    };
}

const MARCH = { from: '2026-03-01', to: '2026-03-31' };

describe('accountant export selection', () => {
    it('picks numbered non-draft documents of the company inside the range, sorted', () => {
        const rows = [
            doc({ id: 'b', number: '2026002', issueDate: '2026-03-20' }),
            doc({ id: 'a', number: '2026001', issueDate: '2026-03-05' }),
            doc({ id: 'draft', status: 'draft', number: null, issueDate: '2026-03-06' }),
            doc({ id: 'april', number: '2026009', issueDate: '2026-04-01' }),
            doc({ id: 'other', number: '1', companyId: 'company-2' as CompanyId }),
            doc({ id: 'cancelled', number: '2026003', status: 'cancelled', issueDate: '2026-03-25' }),
        ];

        expect(selectIssuedDocumentsForExport(rows, COMPANY, MARCH, []).map((r) => r.id)).toEqual(['a', 'b', 'cancelled']);
    });

    it('picks non-cancelled expenses in the range', () => {
        const rows = [
            expense({ id: 'e1', internalNumber: 'EXP2', issueDate: '2026-03-10' }),
            expense({ id: 'e2', internalNumber: 'EXP1', issueDate: '2026-03-10' }),
            expense({ id: 'e3', status: 'cancelled' }),
            expense({ id: 'e4', issueDate: '2026-02-28' }),
            expense({ id: 'e5', issueDate: null }),
        ];

        expect(selectExpensesForExport(rows, COMPANY, MARCH).map((r) => r.id)).toEqual(['e2', 'e1']);
    });

    it('maps an expense with its attachments and skips unsupported or oversized ones', () => {
        const row = expense({ id: 'e1' });
        const attachments = [
            attachment({ id: 'a1', expenseId: 'e1' }),
            attachment({ id: 'a2', expenseId: 'e1', mimeType: 'application/x-msdownload' }),
            attachment({ id: 'a3', expenseId: 'e1', contentBase64: 'x'.repeat(700_001) }),
            attachment({ id: 'a4', expenseId: 'other' }),
            attachment({ id: 'a5', expenseId: 'e1', originalFilename: null, mimeType: 'image/png', contentBase64: btoa('png') }),
        ];

        const { payload, skippedAttachments } = buildExpensePayload(row, attachments, true);

        expect(payload.internal_number).toBe('EXP1');
        expect(payload.supplier_name).toBe('Supplier');
        expect(payload.total).toBe('88.50');
        expect(payload.attachments.map((a) => a.filename)).toEqual(['faktura.pdf', 'EXP1.bin']);
        expect(skippedAttachments).toBe(2);

        expect(buildExpensePayload(row, attachments, false).payload.attachments).toEqual([]);
    });

    it('estimates decoded size from base64 length', () => {
        expect(attachmentDecodedBytes(btoa('abc'))).toBe(3);
        expect(attachmentDecodedBytes(btoa('abcd'))).toBe(4);
        expect(attachmentDecodedBytes(btoa('ab'))).toBe(2);
        expect(attachmentDecodedBytes('')).toBe(0);
    });

    it('plans a single request when under the caps and record batches above them', () => {
        const documents = [doc({ id: 'a', issueDate: '2026-01-10' }), doc({ id: 'b', number: '2', issueDate: '2026-02-10' })];
        const expenses = [expense({ id: 'e1', issueDate: '2026-02-01' })];
        const attachments = [attachment({ id: 'a1', expenseId: 'e1' })];
        const range = { from: '2026-01-01', to: '2026-02-28' };

        const fits = planAccountantExport({ range, documents, series: [], expenses, attachments, companyId: COMPANY, includeAttachments: true });
        expect(fits.batches).toHaveLength(1);
        expect(fits.batches[0]).toEqual({ range, documentIds: ['a', 'b'], expenseIds: ['e1'], attachmentBytes: 13 });
        expect(fits).toMatchObject({ documents: 2, expenses: 1, attachments: 1, attachmentBytes: 13, skippedAttachments: 0 });

        const rows = planAccountantExport({ range, documents, series: [], expenses, attachments, companyId: COMPANY, includeAttachments: true, maxRows: 1 });
        expect(rows.batches.map((b) => [b.range, b.documentIds, b.expenseIds])).toEqual([
            [{ from: '2026-01-10', to: '2026-02-01' }, ['a'], ['e1']],
            [{ from: '2026-02-10', to: '2026-02-10' }, ['b'], []],
        ]);

        const noAttachments = planAccountantExport({ range, documents, series: [], expenses, attachments, companyId: COMPANY, includeAttachments: false });
        expect(noAttachments.attachments).toBe(0);
        expect(noAttachments.attachmentBytes).toBe(0);
    });

    it('keeps every batch within the caps even when one day exceeds them', () => {
        // Five documents and three expenses (13 B attachment each) on one day.
        const documents = ['d1', 'd2', 'd3', 'd4', 'd5'].map((id, i) => doc({ id, number: String(i), issueDate: '2026-03-05' }));
        const expenses = ['e1', 'e2', 'e3'].map((id) => expense({ id, internalNumber: id, issueDate: '2026-03-05' }));
        const attachments = expenses.map((e) => attachment({ id: `att-${e.id}`, expenseId: e.id }));

        const plan = planAccountantExport({
            range: MARCH,
            series: [],
            documents,
            expenses,
            attachments,
            companyId: COMPANY,
            includeAttachments: true,
            maxRows: 2,
            maxAttachmentBytes: 20,
        });

        for (const batch of plan.batches) {
            expect(batch.documentIds.length).toBeLessThanOrEqual(2);
            expect(batch.expenseIds.length).toBeLessThanOrEqual(2);
            expect(batch.attachmentBytes).toBeLessThanOrEqual(20);
        }
        expect(plan.batches.flatMap((b) => b.documentIds)).toEqual(['d1', 'd2', 'd3', 'd4', 'd5']);
        expect(plan.batches.flatMap((b) => b.expenseIds)).toEqual(['e1', 'e2', 'e3']);
        // 5 docs at 2/batch need 3 batches; 3 expenses at 13 B each with a
        // 20 B cap need one per batch - documents are consumed first, so the
        // expenses overflow into further batches.
        expect(plan.batches.length).toBeGreaterThanOrEqual(3);
        expect(plan.batches.every((b) => b.range.from === '2026-03-05' && b.range.to === '2026-03-05')).toBe(true);
    });

    it('splits issued documents at the bulk snapshot cap by default', () => {
        const documents = Array.from({ length: ACCOUNTANT_EXPORT_MAX_DOCUMENTS_PER_BATCH + 1 }, (_, i) =>
            doc({ id: `d${i}`, number: String(i).padStart(3, '0'), issueDate: '2026-03-05' }),
        );

        const plan = planAccountantExport({
            range: MARCH,
            series: [],
            documents,
            expenses: [],
            attachments: [],
            companyId: COMPANY,
            includeAttachments: true,
        });

        expect(plan.batches).toHaveLength(2);
        expect(plan.batches[0].documentIds).toHaveLength(ACCOUNTANT_EXPORT_MAX_DOCUMENTS_PER_BATCH);
        expect(plan.batches[1].documentIds).toHaveLength(1);
    });
});

it('never puts a storage marker, malformed base64 or a decoded attachment above 512KiB into the request', () => {
    const row = expense({ id: 'e1' });
    const invalid = [
        attachment({ id: 'marker', expenseId: 'e1', contentBase64: 'satflux:expense-original:v1:{}' }),
        attachment({ id: 'future', expenseId: 'e1', contentBase64: 'satflux:expense-original:v9:{}' }),
        attachment({ id: 'malformed', expenseId: 'e1', contentBase64: 'c3ludGhldGlj!' }),
        attachment({ id: 'large', expenseId: 'e1', contentBase64: Buffer.alloc(512 * 1024 + 1, 32).toString('base64') }),
    ];
    const selected = buildExpensePayload(row, invalid, true);
    expect(selected.payload.attachments).toEqual([]);
    expect(selected.skippedAttachments).toBe(4);
});

describe('documents kept out of the accountant package by their number series', () => {
    const seriesRow = (id: string, documentType: string, purpose: string | null, isDefault: 0 | 1 = 0): ExportSeriesRow => ({
        id: id as NumberSeriesId,
        companyId: COMPANY as CompanyId,
        documentType: documentType as DocumentType,
        isDefault,
        purpose,
    });
    const series = [
        seriesRow('s-inv', 'invoice', null, 1),
        seriesRow('s-btc', 'invoice', 'bitcoin'),
        seriesRow('s-cn', 'credit_note', null, 1),
        seriesRow('s-btc-cn', 'credit_note', 'bitcoin'),
    ];
    const inSeries = (id: string) => id as NumberSeriesId;

    it('leaves out Bitcoin invoices and credit notes and counts them', () => {
        const rows = [
            doc({ id: 'plain', number: 'INV20260001', issueDate: '2026-03-02' }),
            doc({ id: 'btc', number: 'XBT20260001', issueDate: '2026-03-03', numberSeriesId: inSeries('s-btc') }),
            doc({
                id: 'btc-cn', number: 'XBTD20260001', issueDate: '2026-03-04',
                documentType: 'credit_note' as DocumentType, numberSeriesId: inSeries('s-btc-cn'),
                sourceDocumentId: 'btc' as DocumentId,
            }),
            doc({
                id: 'plain-cn', number: 'CN20260001', issueDate: '2026-03-05',
                documentType: 'credit_note' as DocumentType, sourceDocumentId: 'plain' as DocumentId,
            }),
        ];

        const split = partitionIssuedDocumentsForExport(rows, COMPANY, MARCH, series);
        expect(split.included.map((r) => r.id)).toEqual(['plain', 'plain-cn']);
        expect(split.seriesExcluded.map((r) => r.id)).toEqual(['btc', 'btc-cn']);

        const plan = planAccountantExport({
            range: MARCH, documents: rows, series, expenses: [], attachments: [], companyId: COMPANY, includeAttachments: true,
        });
        expect(plan.documents).toBe(2);
        expect(plan.seriesExcludedDocuments).toBe(2);
        expect(plan.batches.flatMap((b) => b.documentIds)).toEqual(['plain', 'plain-cn']);
    });

    it('leaves out a credit note in the ordinary series when it corrects a Bitcoin invoice from another period', () => {
        const rows = [
            doc({ id: 'btc-feb', number: 'XBT20260001', issueDate: '2026-02-20', numberSeriesId: inSeries('s-btc') }),
            doc({
                id: 'cn-march', number: 'CN20260001', issueDate: '2026-03-10',
                documentType: 'credit_note' as DocumentType, sourceDocumentId: 'btc-feb' as DocumentId,
            }),
        ];

        const split = partitionIssuedDocumentsForExport(rows, COMPANY, MARCH, series);
        expect(split.included).toEqual([]);
        expect(split.seriesExcluded.map((r) => r.id)).toEqual(['cn-march']);
    });

    it('keeps a document out while its series is not on this device yet', () => {
        const rows = [doc({ id: 'unknown', number: 'XBT20260002', issueDate: '2026-03-06', numberSeriesId: inSeries('not-synced') })];

        const plan = planAccountantExport({
            range: MARCH, documents: rows, series, expenses: [], attachments: [], companyId: COMPANY, includeAttachments: true,
        });
        expect(plan.documents).toBe(0);
        expect(plan.seriesExcludedDocuments).toBe(1);
        expect(plan.batches).toEqual([]);
    });

    it('exports everything when the company has no Bitcoin series', () => {
        const rows = [doc({ id: 'plain', number: 'INV20260001', issueDate: '2026-03-02' })];
        const plan = planAccountantExport({
            range: MARCH, documents: rows, series: [seriesRow('s-inv', 'invoice', null, 1)], expenses: [], attachments: [],
            companyId: COMPANY, includeAttachments: true,
        });
        expect(plan).toMatchObject({ documents: 1, seriesExcludedDocuments: 0 });
    });
});

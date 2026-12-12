<?php

namespace App\Services\Invoicing;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Throwable;

class BusinessExpenseImportService
{
    // The size that upload validation allows for one file.
    private const MAX_XML_BYTES = 10 * 1024 * 1024;

    public function __construct(
        protected BusinessExpenseIsdocImportService $isdoc,
        protected BusinessExpensePdfTextImportService $pdfText,
        protected BusinessExpenseFacturXImportService $facturX,
        protected BusinessExpenseXmlInvoiceImportService $xmlInvoice,
    ) {}

    /** @return array{has_isdoc: bool, extraction_source: ?string} */
    public function detectFromUpload(UploadedFile $file): array
    {
        $extension = strtolower($file->getClientOriginalExtension());
        if (! in_array($extension, ['pdf', 'isdoc', 'isdocx', 'xml'], true)) {
            return ['has_isdoc' => false, 'extraction_source' => null];
        }
        $embedded = [];
        if ($extension === 'pdf') {
            $inspection = $this->pdfText->inspectFromPath($this->path($file));
            if (! $inspection['has_embedded_files']) {
                return [
                    'has_isdoc' => false,
                    'extraction_source' => $this->pdfText->hasExtractableFields($inspection['text']) ? 'pdf_text' : null,
                ];
            }
            $embedded = $inspection['embedded_files'];
        }
        // The root element tells an e-invoice from ISDOC, so neither reader is offered the other's file.
        if ($extension === 'xml' && $this->xmlInvoice->draft($this->xml($file)) !== null) {
            return ['has_isdoc' => false, 'extraction_source' => 'einvoice'];
        }
        try {
            $hasIsdoc = $this->isdoc->hasIsdocInUpload($file) || $this->isdoc->hasIsdocInAttachments($embedded);
        } catch (Throwable) {
            $this->invalidStructuredData();
        }
        // ISDOC keeps its priority; the second structured format is read only when there is none.
        if (! $hasIsdoc && $this->facturX->hasInvoice($embedded)) {
            return ['has_isdoc' => false, 'extraction_source' => 'facturx'];
        }

        return ['has_isdoc' => $hasIsdoc, 'extraction_source' => $hasIsdoc ? 'isdoc' : null];
    }

    /** @return array<string, mixed> */
    public function extractFromUpload(UploadedFile $file): array
    {
        $embedded = [];
        $extension = strtolower($file->getClientOriginalExtension());
        if ($extension === 'pdf') {
            $inspection = $this->pdfText->inspectFromPath($this->path($file));
            if (! $inspection['has_embedded_files']) {
                return $this->pdfText->extractFromText($inspection['text']);
            }
            $embedded = $inspection['embedded_files'];
        }
        $invoice = $extension === 'xml' ? $this->xmlInvoice->draft($this->xml($file)) : null;
        if ($invoice !== null) {
            return $invoice;
        }

        try {
            // The same order as detection, so that both name the same source for one file.
            $attachedIsdoc = $this->isdoc->hasIsdocInAttachments($embedded);
            if (($attachedIsdoc || $this->facturX->hasInvoice($embedded)) && ! $this->isdoc->hasIsdocInUpload($file)) {
                return $attachedIsdoc ? $this->isdoc->extractFromAttachments($embedded) : $this->facturX->extract($embedded);
            }

            return $this->isdoc->extractFromUpload($file);
        } catch (Throwable) {
            $this->invalidStructuredData();
        }
    }

    /**
     * Draft from ISDOC only, for the direct import that creates the expense
     * without a review step. A PDF first passes the same bounded inspection as
     * extractFromUpload, so the ISDOC library never parses a PDF that exceeds
     * the size, object or attachment limits.
     *
     * @return array<string, mixed>
     */
    public function extractIsdocFromUpload(UploadedFile $file): array
    {
        if (strtolower($file->getClientOriginalExtension()) !== 'pdf') {
            return $this->isdoc->extractFromUpload($file);
        }

        $inspection = $this->pdfText->inspectFromPath($this->path($file));
        if (! $inspection['has_embedded_files']) {
            throw ValidationException::withMessages([
                'file' => ['No ISDOC data found in this PDF. Use a PDF with embedded ISDOC or upload .isdoc / XML.'],
            ]);
        }
        $embedded = $inspection['embedded_files'];
        // The inspection hands over no attachments when their list is
        // incomplete or one is past the limits. The ISDOC library would then
        // read exactly the attachments the inspection refused to.
        if ($embedded === []) {
            throw ValidationException::withMessages([
                'file' => ['The attachments of this PDF could not be read safely. Upload the .isdoc / XML file itself.'],
            ]);
        }
        // The same order as extraction, so that both read the same source of one file.
        if ($this->isdoc->hasIsdocInAttachments($embedded) && ! $this->isdoc->hasIsdocInUpload($file)) {
            return $this->isdoc->extractFromAttachments($embedded);
        }

        return $this->isdoc->extractFromUpload($file);
    }

    private function path(UploadedFile $file): string
    {
        $path = $file->getRealPath();
        if ($path === false) {
            throw ValidationException::withMessages(['file' => ['Could not read the uploaded file.']]);
        }

        return $path;
    }

    /** The contents of an uploaded XML file, or nothing when it is larger than an upload may be. */
    private function xml(UploadedFile $file): string
    {
        $xml = file_get_contents($this->path($file), false, null, 0, self::MAX_XML_BYTES + 1);

        return $xml === false || strlen($xml) > self::MAX_XML_BYTES ? '' : $xml;
    }

    private function invalidStructuredData(): never
    {
        throw ValidationException::withMessages([
            'file' => ['Could not read structured invoice data. Use valid ISDOC (XML or ISDOCX), a UBL or Cross Industry Invoice XML, a Factur-X / ZUGFeRD PDF or another PDF.'],
        ]);
    }
}

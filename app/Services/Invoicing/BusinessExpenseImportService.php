<?php

namespace App\Services\Invoicing;

use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use Throwable;

class BusinessExpenseImportService
{
    public function __construct(
        protected BusinessExpenseIsdocImportService $isdoc,
        protected BusinessExpensePdfTextImportService $pdfText,
        protected BusinessExpenseFacturXImportService $facturX,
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
        if (strtolower($file->getClientOriginalExtension()) === 'pdf') {
            $inspection = $this->pdfText->inspectFromPath($this->path($file));
            if (! $inspection['has_embedded_files']) {
                return $this->pdfText->extractFromText($inspection['text']);
            }
            $embedded = $inspection['embedded_files'];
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

    private function path(UploadedFile $file): string
    {
        $path = $file->getRealPath();
        if ($path === false) {
            throw ValidationException::withMessages(['file' => ['Could not read the uploaded file.']]);
        }

        return $path;
    }

    private function invalidStructuredData(): never
    {
        throw ValidationException::withMessages([
            'file' => ['Could not read structured invoice data. Use valid ISDOC (XML or ISDOCX), a Factur-X / ZUGFeRD PDF or another PDF.'],
        ]);
    }
}

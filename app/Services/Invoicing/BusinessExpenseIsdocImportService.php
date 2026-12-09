<?php

namespace App\Services\Invoicing;

use Adawolfa\ISDOC\Manager;
use Adawolfa\ISDOC\ReaderException;
use Adawolfa\ISDOC\Schema\Invoice as IsdocInvoiceSchema;
use Adawolfa\ISDOC\Schema\Invoice\Details;
use Adawolfa\ISDOC\Schema\Invoice\DocumentType;
use Adawolfa\ISDOC\Schema\Invoice\Payment;
use Adawolfa\ISDOC\Schema\Invoice\PaymentMeansCode;
use App\Support\Invoicing\SupplierPaymentIban;
use DateTimeInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

class BusinessExpenseIsdocImportService
{
    // The bound that the library applies to ISDOC in a PDF and in an ISDOCX package.
    private const ATTACHED_XML_BYTES = 1 << 18;

    public function hasIsdocInUpload(UploadedFile $file): bool
    {
        $path = $file->getRealPath();
        if ($path === false) {
            return false;
        }

        return $this->hasIsdocAtPath($path, $file->getClientOriginalExtension());
    }

    public function hasIsdocAtPath(string $path, ?string $clientExtension = null): bool
    {
        try {
            $this->readInvoice($path, $clientExtension);

            return true;
        } catch (ReaderException) {
            return false;
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function extractFromUpload(UploadedFile $file): array
    {
        $path = $file->getRealPath();
        if ($path === false) {
            throw ValidationException::withMessages([
                'file' => ['Could not read the uploaded file.'],
            ]);
        }

        return $this->extractFromPath($path, $file->getClientOriginalExtension());
    }

    /**
     * @return array<string, mixed>
     */
    public function extractFromPath(string $path, ?string $clientExtension = null): array
    {
        try {
            $invoice = $this->readInvoice($path, $clientExtension);
        } catch (ReaderException $exception) {
            throw ValidationException::withMessages([
                'file' => [$this->readerErrorMessage($exception)],
            ]);
        }

        return $this->mapInvoice($invoice);
    }

    /**
     * Whether a PDF attachment holds ISDOC that the library's PDF reader passes over.
     *
     * @param  list<string>  $files  Contents of the files attached to one PDF.
     */
    public function hasIsdocInAttachments(array $files): bool
    {
        return $this->attachedInvoice($files) !== null;
    }

    /**
     * @param  list<string>  $files  Contents of the files attached to one PDF.
     * @return array<string, mixed>
     */
    public function extractFromAttachments(array $files): array
    {
        $invoice = $this->attachedInvoice($files);
        if ($invoice === null) {
            throw ValidationException::withMessages([
                'file' => ['No ISDOC data found in this PDF. Use a PDF with embedded ISDOC or upload .isdoc / XML.'],
            ]);
        }

        return $this->mapInvoice($invoice);
    }

    /**
     * The library's PDF reader requires the XML declaration at the first byte, so it finds no ISDOC behind
     * a byte order mark or leading whitespace. Only such attachments are read here; the rest stay with the library.
     * Malformed XML throws, as in the library's own PDF path, so the caller refuses the file instead of reading another source.
     *
     * @param  list<string>  $files
     */
    protected function attachedInvoice(array $files): ?IsdocInvoiceSchema
    {
        $candidates = [];
        foreach ($files as $content) {
            $xml = ltrim(str_starts_with($content, "\xEF\xBB\xBF") ? substr($content, 3) : $content);
            if (! str_starts_with($xml, '<?xml') || ! str_contains($xml, '<Invoice')) {
                continue;
            }
            // Too large to read here or in the library, yet it may be the invoice that the printed pages show.
            if (strlen($content) >= self::ATTACHED_XML_BYTES) {
                return null;
            }
            if (! str_starts_with($content, '<?xml')) {
                $candidates[] = $xml;
            }
        }
        // Two documents do not say which of them the printed pages show.
        if (count($candidates) !== 1) {
            return null;
        }
        try {
            return Manager::create()->getReader()->xml($candidates[0]);
        } catch (ReaderException) {
            return null;
        }
    }

    protected function readInvoice(string $path, ?string $clientExtension = null): IsdocInvoiceSchema
    {
        $reader = Manager::create()->getReader();
        $format = $this->readerFormatForExtension($clientExtension);

        if ($format !== null) {
            return $reader->file($path, IsdocInvoiceSchema::class, $format);
        }

        return $reader->file($path);
    }

    protected function readerFormatForExtension(?string $extension): ?string
    {
        return match (strtolower((string) $extension)) {
            'pdf' => Manager::FORMAT_PDF,
            'isdocx' => Manager::FORMAT_ISDOCX,
            'isdoc', 'xml' => Manager::FORMAT_ISDOC,
            default => null,
        };
    }

    protected function readerErrorMessage(ReaderException $exception): string
    {
        if (str_contains($exception->getMessage(), 'No ISDOC data found in PDF')) {
            return 'No ISDOC data found in this PDF. Use a PDF with embedded ISDOC or upload .isdoc / XML.';
        }

        return 'Could not read ISDOC from this file. Use .isdoc, .isdocx, ISDOC XML, or PDF with embedded ISDOC.';
    }

    /**
     * @return array<string, mixed>
     */
    protected function mapInvoice(IsdocInvoiceSchema $invoice): array
    {
        $details = $this->firstPaymentDetails($invoice);
        $monetary = $invoice->getLegalMonetaryTotal();
        $total = (float) $monetary->getPayableAmount();
        if ($invoice->getDocumentType() === DocumentType::CreditNote) {
            // Negate the source sign; abs() would conceal an unexpected negative original.
            $total = -$total;
        } elseif ($total <= 0) {
            $total = (float) $monetary->getTaxInclusiveAmount();
        }

        $supplierName = $invoice->getAccountingSupplierParty()
            ->getParty()
            ->getPartyName()
            ->getName();

        $externalNumber = $invoice->getId();
        $means = $invoice->getPaymentMeans();
        $reference = trim($details?->getVariableSymbol() ?? '');
        $variableSymbol = $means !== null && count($means) === 1 && preg_match('/^[0-9]{1,10}$/D', $reference)
            ? $reference : null;
        $payment = $this->supplierPaymentMetadata($invoice, $supplierName, $variableSymbol);

        return [
            'source' => 'isdoc',
            ...$payment,
            'title' => $supplierName !== '' ? $supplierName : null,
            'external_number' => $externalNumber,
            'variable_symbol' => $variableSymbol,
            'constant_symbol' => $details?->getConstantSymbol(),
            'specific_symbol' => $details?->getSpecificSymbol(),
            'issue_date' => $this->formatDate($invoice->getIssueDate()),
            'delivery_date' => $this->formatDate($invoice->getTaxPointDate() ?? $invoice->getIssueDate()),
            'due_date' => $details?->getPaymentDueDate()
                ? $this->formatDate($details->getPaymentDueDate())
                : null,
            'total' => round($total, 2),
            'currency' => strtoupper($invoice->getLocalCurrencyCode()),
            'internal_note' => $this->supplierPaymentNote($invoice, $supplierName, $variableSymbol),
        ];
    }

    protected function supplierPaymentNote(IsdocInvoiceSchema $invoice, string $supplier, ?string $variableSymbol): string
    {
        $parts = ['Imported from ISDOC.'];
        $payment = $this->supplierPaymentMetadata($invoice, $supplier, $variableSymbol);
        if ($payment['supplier_name'] !== null) {
            $parts[] = 'Supplier: '.$payment['supplier_name'];
        }
        if ($payment['supplier_iban'] !== null) {
            $parts[] = 'Supplier bank account: '.$payment['supplier_iban'];
        }

        return implode("\n\n", $parts);
    }

    /** @return array{supplier_name: ?string, supplier_iban: ?string, payment_review_required: bool} */
    protected function supplierPaymentMetadata(IsdocInvoiceSchema $invoice, string $supplier, ?string $variableSymbol): array
    {
        $name = $supplier !== '' && mb_strlen($supplier) <= 255 && ! preg_match('/[\p{Cc}\p{Zl}\p{Zp}]/u', $supplier)
            ? $supplier : null;
        $result = ['supplier_name' => $name, 'supplier_iban' => null, 'payment_review_required' => true];
        // The legacy expense projection uses local accounting amounts. A
        // foreign-currency invoice has separate Curr payment amounts, so that
        // projection must not authorize a payment QR. Credit notes and deposits
        // also lack a separate outstanding-balance ledger in this model.
        $monetary = $invoice->getLegalMonetaryTotal();
        $payable = $monetary->getPayableAmount();
        if ($invoice->getForeignCurrencyCode() !== null
            || $invoice->getDocumentType() !== DocumentType::Invoice
            || ! $this->supportsPaymentPrecision($payable)
            || ! $this->supportsPaymentPrecision($monetary->getPaidDepositsAmount())
            || ! $this->supportsPaymentPrecision($monetary->getAlreadyClaimedTaxInclusiveAmount())
            || bccomp($payable, '0', 2) <= 0
            || bccomp($monetary->getPaidDepositsAmount(), '0', 2) !== 0
            || bccomp($monetary->getAlreadyClaimedTaxInclusiveAmount(), '0', 2) !== 0) {
            return $result;
        }

        $accounts = [];
        $means = $invoice->getPaymentMeans();
        if ($means === null || count($means) !== 1) {
            return $result;
        }
        foreach ($means as $payment) {
            if (! in_array($payment->getPaymentMeansCode(), [PaymentMeansCode::CreditTransfer, PaymentMeansCode::MoneyTransferToAnAccount], true)
                || $payment->getPartialPayment() === true
                || ! $this->supportsPaymentPrecision($payment->getPaidAmount())
                || bccomp($payment->getPaidAmount(), $payable, 2) !== 0) {
                return $result;
            }
            // Missing account/name/reference is repairable without changing the
            // monetary proof. Financial ambiguity remains a durable separate flag.
            $result['payment_review_required'] = false;
            $iban = SupplierPaymentIban::normalize($payment->getDetails()?->getIban() ?? '');
            if ($iban === null || $name === null || $variableSymbol === null) {
                return $result;
            }
            $accounts[$iban] = true;
        }
        if (count($accounts) === 1) {
            $result['supplier_iban'] = array_key_first($accounts);
        }

        return $result;
    }

    /** Never let scale-2 comparison discard unsupported source fractions, even trailing zeroes. */
    protected function supportsPaymentPrecision(string $amount): bool
    {
        return preg_match('/^-?(?:[0-9]*\.[0-9]{1,2}|[0-9]+)$/D', $amount) === 1;
    }

    protected function firstPaymentDetails(IsdocInvoiceSchema $invoice): ?Details
    {
        $means = $invoice->getPaymentMeans();
        if ($means === null) {
            return null;
        }

        /** @var Payment $payment */
        foreach ($means as $payment) {
            if ($payment->getDetails() !== null) {
                return $payment->getDetails();
            }
        }

        return null;
    }

    protected function formatDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d');
    }
}

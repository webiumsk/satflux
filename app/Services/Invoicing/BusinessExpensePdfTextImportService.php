<?php

namespace App\Services\Invoicing;

use App\Support\Invoicing\Pdf\ExpensePdfParser;
use App\Support\Invoicing\Pdf\ExpensePdfTextLayout;
use App\Support\Invoicing\SupplierPaymentIban;
use DateTimeImmutable;
use Illuminate\Validation\ValidationException;
use Smalot\PdfParser\Config;
use Smalot\PdfParser\Element\ElementArray;
use Smalot\PdfParser\Header;
use Smalot\PdfParser\PDFObject;
use Throwable;

class BusinessExpensePdfTextImportService
{
    private const MAX_BYTES = 10 * 1024 * 1024;

    private const MAX_PAGES = 25;

    private const MAX_OBJECTS = 20000;

    private const MAX_TEXT_BYTES = 200000;

    private const DECODE_BYTES = 16 * 1024 * 1024;

    private const MAX_EMBEDDED_FILES = 8;

    private const MAX_EMBEDDED_BYTES = 2 * 1024 * 1024;

    private const DOCUMENT_MARKER = '/\b(?:fakt[úu]ra|faktury|invoice|credit\h+note|dobropis|rechnung(?:s\p{L}+)?|factura)\b/iu';

    private const INVOICE_HEADING = 'fakt[úu]ra(?:\h*\p{Pd}\h*da[ňn]ov[ýy]\h+doklad)?|(?:vat\h+|tax\h+)?invoice|rechnung|factura';

    private const INVOICE_NUMBER_LABELS = '[čc][íi]slo\h+fakt[úu]ry|fakt[úu]ra\h+[čc](?:[íi]slo)?\.?|(?:vat\h+|tax\h+)?invoice\h+(?:number|no\.?|#)'
        .'|rechnungsnummer|rechnungs\h*\p{Pd}?\h*nr\.?|rechnung\h+nr\.?|n[úu]mero\h+de\h+factura|factura\h+n(?:[ºo°]|[úu]m)\.?|numer\h+faktury|faktura\h+(?:vat\h+)?nr\.?';

    private const CREDIT_NUMBER_LABELS = 'dobropis\h+[čc](?:[íi]slo)?\.?|credit\h+note\h+(?:number|no\.?|#)';

    private const SELLER_LABELS = 'dod[áa]vate[ľl]|dodavatel|supplier(?:\h+name)?|seller|vendor'
        .'|pred[áa]vaj[úu]ci|prod[áa]vaj[íi]c[íi]|sold\h+by|verk[äa]ufer|lieferant|proveedor|vendedor|emisor|sprzedawca';

    private const BUYER_LABELS = 'odberate[ľl]|odb[ěe]ratel|customer|buyer|bill\h+to'
        .'|kupuj[úu]ci|kupuj[íi]c[íi]|invoiced\h+to|billed\h+to|sold\h+to|k[äa]ufer|rechnungsempf[äa]nger|kunde|cliente|nabywca';

    // A company name on a row of its own. Two-letter legal forms stay upper case because they are also ordinary words.
    private const COMPANY_ROW = '/^[ ]*((?=[\p{Lu}\p{N}])[^\n\t:]{1,80}?[, ]\h*(?:(?i:s\.\h?r\.\h?o\.|spol\.\h+s\h+r\.\h?o\.|a\.\h?s\.|k\.\h?s\.|v\.\h?o\.\h?s\.|LLC|L\.L\.C\.|Ltd\.?|Limited|Inc\.?|Incorporated|Corp\.?|Corporation'
        .'|PLC|LLP|GmbH|S\.r\.l\.|SRL|S\.p\.A\.|SARL|S\.A\.|S\.L\.|B\.V\.|N\.V\.|ApS|Sp\.\h+z\h+o\.\h?o\.|Kft\.?|Zrt\.?|d\.o\.o\.|OÜ|UAB)|AG|UG|KG|SE|SA|SL|BV|NV|AB|AS|Oy))[ ]*$/uD';

    // A tax or company registration printed with its number. A decimal amount after the word is a tax row.
    private const TAX_REGISTRATION = '/(?<!\p{L})(?i:VAT|TVA|IVA|GST|USt\.?\h?\p{Pd}?\h?Id(?:Nr)?\.?|UID|Steuernummer|Tax\h+(?:ID|no\.?|number|registration)|EIN|DI[ČC]|I[ČC]\h*DPH|I[ČC]O|NIP|CIF|NIF)(?!\p{Ll})[^\n]{0,24}?\d{5,}+(?![.,]\d)/u';

    private const NUMBER_LABELS = self::INVOICE_NUMBER_LABELS.'|'.self::CREDIT_NUMBER_LABELS;

    // Headings of credit documents that have no credit-note labels here. Their sign cannot be told from an invoice heading.
    private const UNLABELLED_CREDIT = '/(?:^|[\n\t])\h*(?:opravn[ýy]\h+da[ňn]ov[ýy]\h+doklad|storno\h*(?:fakt[úu]ra|rechnung)|gutschrift|rechnungskorrektur|korrekturrechnung'
        .'|factura\h+rectificativa|nota\h+de\h+cr[ée]dito|faktura\h+koryguj[ąa]ca|korekta)(?![\p{L}\p{N}])/iu';

    private const ISSUE_DATE_LABELS = 'd[áa]tum\h+(?:vystavenia|vyhotovenia)(?:\h+fakt[úu]ry)?|datum\h+vystaven[íi]|(?:vat\h+|tax\h+)?invoice\h+date|issue\h+date|date\h+of\h+issue'
        .'|rechnungsdatum|ausstellungsdatum|fecha\h+de\h+(?:emisi[óo]n|factura)|data\h+wystawienia';

    private const DUE_DATE_LABELS = 'd[áa]tum\h+splatnosti|datum\h+splatnosti|due\h+date|payment\h+due\h+date|date\h+due'
        .'|f[äa]lligkeitsdatum|f[äa]llig\h+am|zahlbar\h+bis|fecha\h+de\h+vencimiento|termin\h+p[łl]atno[śs]ci';

    private const DELIVERY_DATE_LABELS = 'd[áa]tum\h+dodania(?:\h+slu[žz]by)?|datum\h+(?:dod[áa]n[íi]|zdaniteln[ée]ho\h+pln[ěe]n[íi])|delivery\h+date|tax\h+point\h+date'
        .'|d[áa]tum\h+zdanite[ľl]n[ée]ho\h+plnenia|d[áa]tum\h+vzniku\h+da[ňn]ovej\h+povinnosti|leistungsdatum|lieferdatum|data\h+sprzeda[żz]y';

    private const ENGLISH_MONTH = '(?i:Jan(?:uary)?|Feb(?:ruary)?|Mar(?:ch)?|Apr(?:il)?|May|Jun(?:e)?|Jul(?:y)?|Aug(?:ust)?|Sep(?:tember)?|Oct(?:ober)?|Nov(?:ember)?|Dec(?:ember)?)';

    private const SYMBOL_LABELS = 'variabiln[ýyíi]\h+symbol|variable\h+symbol|VS';

    // A bare space is a field separator only before a currency code or euro sign.
    private const CURRENCY_WORDS = 'currency|mena|měna|w[äa]hrung';

    private const CURRENCY_LABELS = '(?:'.self::CURRENCY_WORDS.')(?=\h*[:\t\n]|\h+(?:[A-Z]{3}\b|[€£$]))';

    private const CURRENCIES = 'EUR|USD|GBP|CZK|CHF|PLN|HUF|SEK|NOK|DKK|RON';

    // A code or a symbol. The dollar sign names one currency only while the document shows no other dollar.
    private const CURRENCY_MARKER = '(?:'.self::CURRENCIES.')|[€£$]';

    private const SYMBOL_CURRENCIES = ['€' => 'EUR', '£' => 'GBP', '$' => 'USD'];

    private const OTHER_DOLLARS = '/\b(?:CAD|AUD|NZD|SGD|HKD|MXN|Canada|Australia|New\h+Zealand|Singapore|Hong\h+Kong|M[ée]xico)\b|\b(?!US\$)[A-Za-z]{1,2}\$/u';

    // Later labels are also ordinary words, so they need a colon, a cell boundary or an amount.
    private const TOTAL_LABELS = 'celkom\h+k\h+[úu]hrade|celkem\h+k\h+[úu]hrad[ěe]|celkov[áa]\h+suma|(?:total\h+)?amount\h+due|total\h+due|grand\h+total|invoice\h+total'
        .'|(?:suma\h+na\h+[úu]hradu|[čc]iastka\h+k\h+[úu]hrade|[čc][áa]stka\h+k\h+[úu]hrad[ěe]|spolu\h+k\h+[úu]hrade|k\h+[úu]hrad[ěe]|balance\h+due|amount\h+payable|total\h+payable'
        .'|zu\h+zahlen(?:der\h+betrag)?|gesamtbetrag|rechnungsbetrag|total\h+a\h+pagar|importe\h+total|(?:razem\h+)?do\h+zap[łl]aty)(?=\h*(?::|\t|\n|$)|\h+(?:'.self::MONEY_START.'))';

    private const PAID_LABELS = '(?:uhraden[áaéeo]|uhrazen[áaéeo]|zaplaten[áaéeo]|zaplacen[áaéeo])(?:\h+(?:z[áa]loh[ay]|sum[ay]|[čc][áa]stk[ay]))?|paid\h+amount|amount\h+paid|prijat[áa]\h+z[áa]loha|paid\h+deposit|paid';

    private const MONEY_START = '[+\-\d\p{Sc}]|(?-i:(?!(?:AMOUNT|DUE|TAX|VAT|GST|DPH|IVA|TVA)\b)[A-Z]{3})\h*(?:[+\-\d\p{Sc}]|(?-i:[A-Z]{3})\h*[+\-\d])';

    // A payable label starts a row or cell. After a colon or spaced dash, require a label colon or a monetary value.
    private const PAYABLE_FIELD = '(?:(?m:^|(?<=\t))[ ]*(?:'.self::TOTAL_LABELS.')'
        .'|(?<=:|\h\p{Pd}\h)[ ]*(?:'.self::TOTAL_LABELS.')(?=\h*(?::|(?-i:'.self::CURRENCIES.')\b|'.self::MONEY_START.')))';

    private const PRINTED_TOTAL_LABEL = 'total(?=\h*+(?::\h*+)?(?:\n\h*+)?(?:'.self::MONEY_START.'))';

    // A row or cell labelled "Total amount" can supply the gross amount.
    private const GROSS_LABEL = 'total[ ]+amount(?=\h*+(?::|\n|$|(?-i:'.self::CURRENCIES.')\b|'.self::MONEY_START.'))';

    // ISO 4217 codes that the reader does not resolve, and BTC. Beside a number they still show that the text names a currency.
    private const OTHER_CURRENCY_CODES = 'AED|AFN|ALL|AMD|ANG|AOA|ARS|AUD|AWG|AZN|BAM|BBD|BDT|BGN|BHD|BIF|BMD|BND|BOB|BRL|BSD|BTC|BTN|BWP|BYN|BZD'
        .'|CAD|CDF|CLP|CNY|COP|CRC|CUP|CVE|DJF|DOP|DZD|EGP|ERN|ETB|FJD|FKP|GEL|GHS|GIP|GMD|GNF|GTQ|GYD|HKD|HNL|HTG|IDR|ILS|INR|IQD|IRR|ISK'
        .'|JMD|JOD|JPY|KES|KGS|KHR|KMF|KPW|KRW|KWD|KYD|KZT|LAK|LBP|LKR|LRD|LSL|LYD|MAD|MDL|MGA|MKD|MMK|MNT|MOP|MRU|MUR|MVR|MWK|MXN|MYR|MZN'
        .'|NAD|NGN|NIO|NPR|NZD|OMR|PAB|PEN|PGK|PHP|PKR|PYG|QAR|RSD|RUB|RWF|SAR|SBD|SCR|SDG|SGD|SHP|SLE|SOS|SRD|SSP|STN|SYP|SZL'
        .'|THB|TJS|TMT|TND|TOP|TRY|TTD|TWD|TZS|UAH|UGX|UYU|UZS|VES|VND|VUV|WST|XAF|XCD|XOF|XPF|YER|ZAR|ZMW|ZWG';

    // The last word of a "Total" label that counts something, such as "Total items", instead of summing money.
    private const COUNTED_TOTAL = 'items?|lines?|positions?|quantity|qty\.?|units?|pieces?|pcs\.?|packages?|hours?|days?|pages?|weight';

    // A count: a whole number, alone or with a unit. A decimal, a currency or anything else can be money.
    private const COUNT_VALUE = '\d{1,9}(?:\h*(?:'.self::COUNTED_TOTAL.'|hrs?\.?|h|kg))?\h*(?:\n|\t|$)';

    // Set for each document before its amounts are read.
    private bool $dollarIsUsd = true;

    /**
     * Internal inspection only. The orchestration service never exposes raw text.
     * Any embedded file keeps the document on the structured reader path; the contents of
     * the typed attachments are passed on so that a structured reader need not parse the PDF again.
     *
     * @return array{has_embedded_files: bool, text: string, embedded_files: list<string>}
     */
    public function inspectFromPath(string $path): array
    {
        if (! is_file($path) || ! is_readable($path) || filesize($path) > self::MAX_BYTES) {
            $this->invalidPdf();
        }

        try {
            $config = new Config;
            $config->setDecodeMemoryLimit(self::DECODE_BYTES);
            $config->setRetainImageContent(false);
            $parser = new ExpensePdfParser($config);
            $pdf = $parser->parseFile($path);
            if (count($pdf->getObjects()) > self::MAX_OBJECTS) {
                $this->invalidPdf();
            }
            $attachments = $pdf->getObjectsByType('EmbeddedFile');
            if ($attachments !== []) {
                $complete = count($attachments) <= self::MAX_EMBEDDED_FILES;
                foreach ($complete ? $pdf->getObjects() : [] as $object) {
                    $header = $object->getHeader();
                    // An attachment whose stream omits the type would stay unseen beside the typed ones.
                    if ($header !== null && $this->hasEmbeddedFileReference($header, array_values($attachments))) {
                        $complete = false;
                        break;
                    }
                }
                $files = [];
                // An incomplete list is not handed over: it could hide a second invoice. The same holds past the size limit.
                foreach ($complete ? $attachments : [] as $attachment) {
                    $content = (string) $attachment->getContent();
                    if (strlen($content) > self::MAX_EMBEDDED_BYTES) {
                        $files = [];
                        break;
                    }
                    if ($content !== '') {
                        $files[] = $content;
                    }
                }

                return ['has_embedded_files' => true, 'text' => '', 'embedded_files' => $files];
            }
            foreach ($pdf->getObjects() as $object) {
                $header = $object->getHeader();
                if ($header !== null && $this->hasEmbeddedFileReference($header)) {
                    return ['has_embedded_files' => true, 'text' => '', 'embedded_files' => []];
                }
            }

            $pages = $pdf->getPages();
            if (count($pages) > self::MAX_PAGES) {
                $this->invalidPdf();
            }
            $text = '';
            foreach ($pages as $page) {
                // Only actual PDF pages, not visible control characters, delimit pages.
                $part = str_replace("\f", ' ', $page->getText());
                if (strlen($text) + strlen($part) + 3 > self::MAX_TEXT_BYTES) {
                    $this->invalidPdf();
                }
                $text .= $part."\n\f\n";
            }

            return ['has_embedded_files' => false, 'text' => $text, 'embedded_files' => []];
        } catch (Throwable) {
            // Parser messages can contain document text or local paths.
            $this->invalidPdf();
        }
    }

    /**
     * Whether the container names an attachment stream that is not among the collected ones.
     *
     * @param  list<PDFObject>  $collected
     */
    private function hasEmbeddedFileReference(Header|ElementArray $container, array $collected = []): bool
    {
        // /EF also identifies attachments whose streams omit optional /Type headers.
        if ($container instanceof Header && $container->has('EF')) {
            $streams = $container->get('EF');
            $streams = $streams instanceof PDFObject ? $streams->getHeader() : $streams;
            if ($collected === [] || ! $streams instanceof Header) {
                return true;
            }
            foreach ($streams->getElements() as $stream) {
                if (! in_array($stream, $collected, true)) {
                    return true;
                }
            }
        }
        $elements = $container instanceof Header ? $container->getElements() : $container->getRawContent();
        foreach ($elements as $element) {
            // Referenced objects are inspected separately; do not follow cyclic PDF links.
            if (($element instanceof Header || $element instanceof ElementArray) && $this->hasEmbeddedFileReference($element, $collected)) {
                return true;
            }
        }

        return false;
    }

    public function hasExtractableFields(string $text): bool
    {
        return $this->fieldsFromText($text) !== [];
    }

    /** @return array<string, mixed> */
    public function extractFromText(string $text): array
    {
        $fields = $this->fieldsFromText($text);
        if ($fields === []) {
            throw ValidationException::withMessages([
                'file' => ['No supported invoice fields were found in this PDF. Image-only scans require OCR.'],
            ]);
        }

        $note = 'Imported from text PDF. Check extracted fields against the original document.';
        $paid = $this->values($text, self::PAID_LABELS, true);
        if ($paid !== []) {
            $paidAmount = $this->unique($paid, fn (string $value) => $this->amount($value));
            $note .= "\nPayment amount: ".($paidAmount ?? 'unknown');
        }
        $paidDates = $this->values($text, 'd[áa]tum\h+[úu]hrady|datum\h+[úu]hrady|payment\h+date|date\h+paid', true);
        if ($paidDates !== []) {
            $note .= "\nPayment date: ".($this->unique($paidDates, fn (string $value) => $this->date($value)) ?? 'unknown');
        }

        return [
            'source' => 'pdf_text',
            'payment_review_required' => true,
            ...$fields,
            'internal_note' => $note,
        ];
    }

    /** @return array<string, mixed> */
    private function fieldsFromText(string $text): array
    {
        if (strlen($text) > self::MAX_TEXT_BYTES || ! mb_check_encoding($text, 'UTF-8')) {
            $this->invalidPdf();
        }
        $text = str_replace(["\r\n", "\r", "\xc2\xa0", "\xe2\x80\xaf"], ["\n", "\n", ' ', ' '], $text);
        $text = preg_replace('/\n?\f\n?/u', "\n\f\n", $text);
        $this->dollarIsUsd = ! preg_match(self::OTHER_DOLLARS, $text);
        // Annex numbers, dates and payees are references, even when the invoice itself is unnumbered.
        // Annexes are told from the raw pages, before a layout rule can rewrite a marker row or read an annex row.
        $text = implode("\f", $this->documentPages($text));
        // Bring the layouts that text extraction produces for one field table to "label: value" rows.
        $text = ExpensePdfTextLayout::separateJoinedIdentifiers($text, self::INVOICE_NUMBER_LABELS);
        // In a credit document, an invoice heading with a number refers to the corrected invoice.
        if (! in_array('credit_note', $this->documentTypes($text), true) && ! preg_match(self::UNLABELLED_CREDIT, $text)) {
            $text = ExpensePdfTextLayout::labelHeadingIdentifiers($text, self::INVOICE_HEADING, fn (string $value): bool => $this->date($value) !== null);
        }
        $text = ExpensePdfTextLayout::moveLabelCurrencies($text, self::CURRENCIES);
        $text = ExpensePdfTextLayout::pairLabelColumns($text, $this->acceptsLabelledValue(...));
        $pages = $this->documentPages($text);
        $text = implode("\n\f\n", $pages);
        if (! preg_match(self::DOCUMENT_MARKER, $text)) {
            return [];
        }

        $fields = [];
        $number = $this->unique($this->values($text, self::NUMBER_LABELS), fn (string $value) => $this->invoiceNumber($value));
        if ($number !== null) {
            $fields['external_number'] = $number;
        }
        $summary = $this->invoiceSummary($pages, $number);
        // Validate every selected payment summary against all non-annex pages.
        if ($summary['payment'] !== '' && $this->hasUnreadableTotal($text)) {
            $summary['payment'] = '';
        }
        $invoicePage = $summary['header'];
        $symbol = $this->unique($this->values($summary['fields'], self::SYMBOL_LABELS),
            fn (string $value) => preg_match('/^\d{1,10}$/D', $value) ? $value : null);
        if ($symbol !== null) {
            $fields['variable_symbol'] = $symbol;
        }

        foreach ([
            'issue_date' => self::ISSUE_DATE_LABELS,
            'delivery_date' => self::DELIVERY_DATE_LABELS,
            'due_date' => self::DUE_DATE_LABELS,
        ] as $field => $labels) {
            $date = $this->unique($this->values($summary['fields'], $labels), fn (string $value) => $this->date($value));
            if ($date !== null) {
                $fields[$field] = $date;
            }
        }

        // An invoice cannot fall due before it is issued, so such a pair was read from the wrong rows.
        if (($fields['due_date'] ?? '9999') < ($fields['issue_date'] ?? '')) {
            unset($fields['issue_date'], $fields['due_date']);
        }

        $payableValues = $this->values($summary['payment'], self::PAYABLE_FIELD);
        $grossValues = $this->values($summary['payment'], self::GROSS_LABEL, true);
        // A bare "Total" row supplies the amount only when no qualified total is printed.
        $printedValues = $payableValues === [] && $grossValues === [] ? $this->values($summary['payment'], self::PRINTED_TOTAL_LABEL, true) : [];
        $amount = $this->unique($payableValues ?: $grossValues ?: $printedValues, $this->amount(...));
        if ($printedValues !== [] && $amount !== null && $this->hasLargerQualifiedTotal($summary['payment'], $amount)) {
            $amount = null;
        }
        $settledBalance = null;
        $settledTotal = $this->settledTotal($summary['payment'], array_merge($payableValues, $grossValues), $amount);
        if ($settledTotal !== null) {
            [$amount, $settledBalance] = [$settledTotal, '0.00'];
        }
        $declared = $this->values($summary['payment'], self::CURRENCY_LABELS, true);
        $contextCurrencies = $this->currencyTokens($summary['payment']);
        if ($declared === [] && $contextCurrencies === [] && $amount !== null && $invoicePage !== null && $invoicePage !== $summary['payment']) {
            $declared = $this->values($invoicePage, self::CURRENCY_LABELS, true);
            if ($declared !== []) {
                $contextCurrencies = $this->currencyTokens($invoicePage);
            }
        }
        $currencies = $declared;
        $markedGross = false;
        $amountCurrencies = [];
        if ($amount !== null) {
            // Compare the balance only with printed totals on identified invoice pages.
            $printedTotals = [];
            $invalidTotal = false;
            $comparisonPages = $summary['comparisonPages'] ?? [$summary['payment']];
            $grossByPage = array_map(fn (string $page) => $this->values($page, self::GROSS_LABEL, true), $comparisonPages);
            $allGross = array_merge(...$grossByPage);
            $markedGross = (bool) preg_match('/'.self::CURRENCY_MARKER.'/u', implode("\n", $allGross));
            foreach ($comparisonPages as $index => $page) {
                $pageTotals = array_merge($grossByPage[$index], $this->values($page, self::PRINTED_TOTAL_LABEL, true));
                if ($allGross !== []) {
                    // A gross total must agree with the balance on every identified invoice page.
                    array_push($pageTotals, ...$this->values($page, self::PAYABLE_FIELD));
                }
                // The header is first. Compare its gross total with declarations on identified continuations.
                $comparesHeaderGross = $index > 0 && $grossByPage[0] !== [];
                if ($pageTotals === [] && ! $comparesHeaderGross) {
                    continue;
                }
                array_push($printedTotals, ...$pageTotals);
                foreach ($this->values($page, self::CURRENCY_LABELS, true) as $pageDeclaration) {
                    $currencies[] = $pageDeclaration;
                    $pageCurrency = $this->currency($pageDeclaration);
                    if ($pageCurrency === null) {
                        $invalidTotal = true;
                    } else {
                        $amountCurrencies[] = $pageCurrency;
                    }
                }
            }
            $conflict = false;
            foreach (array_merge($payableValues, $printedTotals) as $value) {
                $normalized = $this->amount($value);
                if ($normalized === null) {
                    $invalidTotal = true;

                    continue;
                }
                if ($normalized !== $amount && $normalized !== $settledBalance) {
                    $conflict = true;
                }
                if (preg_match('/'.self::CURRENCY_MARKER.'/u', $value, $marker)) {
                    // An ambiguous dollar sign leaves the currency for review without discarding the amount.
                    $markedCurrency = $this->currency($marker[0]);
                    if ($markedCurrency !== null) {
                        $amountCurrencies[] = $markedCurrency;
                    }
                }
            }
            if ($amountCurrencies !== []) {
                $declaredCurrencies = array_filter(array_map($this->currency(...), $declared));
                $conflict = $conflict || count(array_unique(array_merge($amountCurrencies, $declaredCurrencies))) > 1;
            }
            if ($printedTotals !== [] && $conflict && $this->documentType($summary['fields']) !== null) {
                $fields['payment_review_required'] = true;
            }
            if ($conflict || $invalidTotal) {
                $amount = null;
            }
        }
        if ($amount !== null && (float) $amount > 0) {
            $amount = match ($this->documentType($summary['fields'])) {
                'invoice' => $amount,
                'credit_note' => '-'.$amount,
                default => null,
            };
        }
        if ($amount !== null) {
            $fields['total'] = (float) $amount;
        } elseif ($this->statesTotal($text)) {
            // The text states a total that was withheld: totals that disagree, also across pages whose payment
            // summary was therefore not selected, an unreadable one, or one whose sign the document type does not
            // tell. Only a draft without this mark is known to state no total.
            $fields['total_unresolved'] = true;
        }
        // A marked gross total identifies the invoice currency even when item prices show an exchange rate.
        if (! $markedGross || $amount === null) {
            array_push($currencies, ...$contextCurrencies);
        }
        $currency = $this->unique(array_merge($currencies, $amountCurrencies), $this->currency(...));
        if ($currency !== null) {
            $fields['currency'] = $currency;
        } elseif ($this->currencyTokens($text) !== [] || $this->values($text, self::CURRENCY_LABELS, true) !== [] || $this->namesOtherCurrency($text)) {
            // The text shows a currency that could not be told: several, an unknown one, or one outside the rows read.
            // Only a draft without this mark is known to name no currency.
            $fields['currency_unresolved'] = true;
        }

        // A disputed payable currency alone cannot establish a draft without another invoice field.
        if (! array_intersect_key($fields, array_flip(['external_number', 'issue_date', 'delivery_date', 'due_date', 'total', 'payment_review_required']))) {
            return [];
        }
        // Whether the document asks for a payment or returns one. Left out when the text does not tell.
        $type = $this->documentType($summary['fields']);
        if ($type !== null) {
            $fields['document_type'] = $type;
        }
        $header = $this->supplierHeader($invoicePage ?? '');
        $sellers = $this->partyNames($invoicePage ?? '', self::SELLER_LABELS);
        $supplier = $this->unique($sellers, fn (string $value) => $this->supplierName($value));
        if ($supplier !== null) {
            $buyers = $this->partyNames($invoicePage ?? '', self::BUYER_LABELS);
            if (in_array($this->partyKey($supplier), array_map($this->partyKey(...), $buyers), true)) {
                $supplier = null;
            }
        }
        if ($supplier === null && $sellers === [] && ($supplier = $this->inferredSupplier($invoicePage ?? '')) !== null) {
            // The reviewer must confirm a supplier that no role label names. It never brings an account with it.
            $fields['supplier_inferred'] = true;
        }
        if ($supplier !== null) {
            $fields['supplier_name'] = $supplier;
            $fields['title'] = $supplier;
        }
        // Accounts in the buyer's section are not supplier payment instructions.
        // A seller identified only after the buyer boundary cannot establish ownership of an earlier account.
        $ibans = $supplier !== null && $this->partyNames($header, self::SELLER_LABELS) === []
            ? [] : $this->issuerIbans($header);
        $iban = $this->unique($ibans, fn (string $value) => SupplierPaymentIban::normalize($value));
        if ($iban !== null) {
            $fields['supplier_iban'] = $iban;
        }

        return $fields;
    }

    /** @return list<string> Non-empty pages without marked annexes. */
    private function documentPages(string $text): array
    {
        return array_values(array_filter(explode("\f", $text), static fn (string $page): bool => trim($page) !== ''
            && ! preg_match('/^\s*(?:service\h+details?|annex|appendix|príloha|příloha)(?:\h+\d+)?\h*:?\h*(?=\n|$)/iu', $page)));
    }

    /** Whether any page that is not an annex prints a total row, whatever its value and whichever summary was selected. */
    private function statesTotal(string $text): bool
    {
        return $this->values($text, self::PAYABLE_FIELD, includeEmpty: true) !== []
            || $this->values($text, self::GROSS_LABEL, lineOnly: true, includeEmpty: true) !== []
            || $this->values($text, self::PRINTED_TOTAL_LABEL, lineOnly: true) !== []
            // A colon marks a bare or qualified "Total" row as a field, also when its value is missing or not an amount.
            // A row that counts something states no total of money, but only while its value is a count as well.
            || preg_match('/(?:^|\n|\t)\h*total(?!(?:\h+[^\n\t\d:]*?)?\h+(?:'.self::COUNTED_TOTAL.')\h*:\h*'.self::COUNT_VALUE.')(?:\h+[^\n\t\d:]{1,40}?)?\h*:/iu', $text) === 1;
    }

    private function hasUnreadableTotal(string $text): bool
    {
        $totals = array_merge(
            $this->values($text, self::PAYABLE_FIELD, includeEmpty: true),
            $this->values($text, self::GROSS_LABEL, lineOnly: true, includeEmpty: true),
        );
        foreach ($totals as $value) {
            if ($this->amount($value) === null) {
                return true;
            }
        }

        return false;
    }

    private function currency(string $value): ?string
    {
        return match (true) {
            $value === '$' => $this->dollarIsUsd ? 'USD' : null,
            isset(self::SYMBOL_CURRENCIES[$value]) => self::SYMBOL_CURRENCIES[$value],
            (bool) preg_match('/^(?:'.self::CURRENCIES.')$/D', $value) => $value,
            default => null,
        };
    }

    /**
     * The printed total of an invoice that its own payment rows settle in full.
     * A zero balance alone never replaces the total: the paid amount must equal it.
     *
     * @param  list<string>  $totals  Payable and gross values of the selected summary.
     */
    private function settledTotal(string $summary, array $totals, ?string $amount): ?string
    {
        if ($totals === [] || ($amount !== null && $amount !== '0.00')) {
            return null;
        }
        $paid = $this->unique($this->values($summary, self::PAID_LABELS, true), $this->amount(...));
        if ($paid === null || (float) $paid <= 0) {
            return null;
        }
        $printed = [];
        foreach (array_merge($totals, $this->values($summary, self::PRINTED_TOTAL_LABEL, true)) as $value) {
            $normalized = $this->amount($value);
            if ($normalized === null) {
                return null;
            }
            $printed[$normalized] = true;
        }
        unset($printed['0.00']);

        return array_keys($printed) === [$paid] ? $paid : null;
    }

    /**
     * A bare "Total" can be a net amount when another row, such as "Total incl. VAT", prints a larger or unreadable one.
     */
    private function hasLargerQualifiedTotal(string $summary, string $amount): bool
    {
        // A colon marks the row as a field, so its value counts even when it is missing or not an amount.
        preg_match_all('/(?:^|\n|\t)\h*total\h+[^\n\t\d:]{1,40}?\h*(?::\h*(?:\n\h*)?([^\n\t]*)|((?:'.self::MONEY_START.')[^\n\t]*))/iu', $summary, $rows, PREG_SET_ORDER);
        foreach ($rows as $row) {
            $qualified = $this->amount(trim($row[2] ?? $row[1]));
            if ($qualified === null || (float) $qualified > (float) $amount) {
                return true;
            }
        }

        return false;
    }

    /** Whether a value printed in a column of its own fits the type of its label. Null for an untyped label. */
    private function acceptsLabelledValue(string $label, string $value): ?bool
    {
        $names = static fn (string $labels): bool => (bool) preg_match('/^(?:'.$labels.')$/iuD', $label);

        return match (true) {
            $names(self::ISSUE_DATE_LABELS.'|'.self::DUE_DATE_LABELS.'|'.self::DELIVERY_DATE_LABELS) => $this->date($value) !== null,
            $names(self::CURRENCY_WORDS) => $this->currency($value) !== null,
            $names(self::SYMBOL_LABELS) => (bool) preg_match('/^\d{1,10}$/D', $value),
            default => null,
        };
    }

    /** @return list<string> */
    private function currencyTokens(string $text): array
    {
        preg_match_all('/\b(?:'.self::CURRENCIES.')\b|[€£]|(?<![A-Za-z])\$/u', $text, $matches);

        return $matches[0];
    }

    /** Whether an amount stands beside a currency code that the reader does not resolve. A part of an identifier is no amount. */
    private function namesOtherCurrency(string $text): bool
    {
        // A document number is an identifier whatever it looks like. Only a value that the reader would take for the
        // number is left out, so a goods row under an empty label and the same text in another row still count.
        $rows = preg_replace('/(?<![\p{L}\p{N}])(?:'.self::NUMBER_LABELS.')(?![\p{L}\p{N}])\h*:?[ \t]*(?:\n[ \t]*)?'
            .'[\p{L}\p{N}][\p{L}\p{N}\/._*-]{0,63}(?:\h+strana\h+\d+\/\d+)?\h*(?=[\n\r\t]|$)/iu', '', $text);
        $codes = '(?:'.self::OTHER_CURRENCY_CODES.')';
        // Neither side continues an identifier such as "INV-TOP2026", "PHP2026-001" or "PHP2026/001". A minus after a
        // space is a sign, and a slash before a word, as in "10/month", is a price per unit.
        $start = '(?<![\p{L}\p{N}\/._*])(?<![\p{L}\p{N}]-)';
        // The bounded numbers keep the scan linear on long rows of numbers. The gap to the code can be any width.
        $found = $rows === null ? false : preg_match('/'.$start.'\d[\d .,]{0,40}+[ ]*+\t?'.$codes.'\b'
            .'|'.$start.$codes.'(?:[ ]*|\t|[ \t]+[+\-][ ]*)\d[\d .,]{0,40}(?![\p{L}\p{N}_*-]|\/\d)/u', $rows);

        // A scan that fails proves nothing, so the currency stays in doubt.
        return $found !== 0;
    }

    private function documentType(string $text): ?string
    {
        $types = $this->documentTypes($text);

        return count($types) === 1 && ($types[0] === 'credit_note' || ! preg_match(self::UNLABELLED_CREDIT, $text)) ? $types[0] : null;
    }

    /** @return list<string> */
    private function documentTypes(string $text): array
    {
        $types = [];
        foreach ([
            'invoice' => [self::INVOICE_NUMBER_LABELS, self::INVOICE_HEADING],
            'credit_note' => [self::CREDIT_NUMBER_LABELS, 'dobropis|credit\h+note'],
        ] as $type => [$numberLabels, $heading]) {
            if ($this->values($text, $numberLabels, true) !== []
                || preg_match('/(?:^|\n)\h*(?:'.$heading.')\h*(?=\n|$)/iu', $text)) {
                $types[] = $type;
            }
        }

        return $types;
    }

    /** @return list<string> */
    private function issuerIbans(string $header): array
    {
        return $this->values($this->alignBankTable($header), 'IBAN');
    }

    private function alignBankTable(string $header): string
    {
        // Some PDF tables emit their three labels before their three values.
        // Realign only the complete bank-name/IBAN/BIC table, never arbitrary gaps.
        return (string) preg_replace_callback('/((?:^|\n)\h*(?:bankov[ée]\h+spojenie|bank\h+details)\h*\n)\h*IBAN\h*\n\h*(?:BIC\/SWIFT|BIC|SWIFT)\h*\n[^\n]+\n([^\n]+)\n\h*([A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?)\h*(?=\n|$)/iu',
            static fn (array $matches): string => $matches[1].'IBAN: '.trim($matches[2])."\nBIC/SWIFT: ".$matches[3], $header);
    }

    private function invoiceNumber(string $value): ?string
    {
        if (! preg_match('/^([\p{L}\p{N}][\p{L}\p{N}\/._*-]{0,63})(?:\h+strana\h+([1-9][0-9]{0,5})\/([1-9][0-9]{0,5}))?$/iuD', $value, $parts)) {
            return null;
        }

        return isset($parts[2]) && (int) $parts[2] > (int) $parts[3] ? null : $parts[1];
    }

    /**
     * @param  list<string>  $pages  Non-empty invoice pages excluding marked annexes.
     * @return array{header: ?string, fields: string, payment: string, comparisonPages?: list<string>}
     */
    private function invoiceSummary(array $pages, ?string $number): array
    {
        $text = implode("\n\f\n", $pages);
        if (count($pages) === 1) {
            return ['header' => $text, 'fields' => $text, 'payment' => $text];
        }
        $unresolved = ['header' => null, 'fields' => '', 'payment' => ''];
        $numbered = array_filter($pages, fn (string $page): bool => $this->values($page, self::NUMBER_LABELS) !== []);
        if ($number === null) {
            if ($numbered === []) {
                $invoicePages = array_filter($pages, fn (string $page): bool => $this->documentType($page) !== null
                    || $this->values($page, self::PAYABLE_FIELD.'|'.self::ISSUE_DATE_LABELS.'|'.self::DUE_DATE_LABELS.'|'.self::DELIVERY_DATE_LABELS) !== []
                    || $this->sellerKeys($page) !== [] || $this->accountKeys($page) !== []);
                if (count($invoicePages) === 1) {
                    $page = reset($invoicePages);
                    if ($this->documentType($page) !== null) {
                        return ['header' => $page, 'fields' => $page, 'payment' => $page];
                    }
                }
            }
            // Keep dates from one dated page without combining different invoice identities.
            $dateLabels = self::ISSUE_DATE_LABELS.'|'.self::DELIVERY_DATE_LABELS.'|'.self::DUE_DATE_LABELS;
            $dated = array_filter($pages, fn (string $page): bool => $this->values($page, $dateLabels) !== []);

            return ['header' => null, 'fields' => count($dated) === 1 ? reset($dated) : '', 'payment' => ''];
        }

        // An invoice and a credit note can share a number and seller but have opposite payment directions.
        if (count($this->documentTypes($text)) > 1) {
            return $unresolved;
        }

        $header = null;
        foreach ($numbered as $page) {
            $issue = $this->unique($this->values($page, self::ISSUE_DATE_LABELS), fn (string $value) => $this->date($value));
            $due = $this->unique($this->values($page, self::DUE_DATE_LABELS), fn (string $value) => $this->date($value));
            if ($issue !== null && $due !== null) {
                if ($header !== null) {
                    return $unresolved;
                }
                $header = $page;
            }
        }

        $partial = $header === null;
        if ($partial) {
            // A repeated footer on a page of its own is not a competing invoice.
            $numbered = array_filter($numbered, static fn (string $page): bool => ! preg_match(
                '/^\s*(?:'.self::NUMBER_LABELS.')(?![\p{L}\p{N}])\h*:?[ \t]*[^\n\r]+\s*$/iuD', $page
            ));
            if (count($numbered) !== 1) {
                return $unresolved;
            }
            $header = reset($numbered);
        }

        $sellers = $this->sellerKeys($header);
        $accounts = $this->accountKeys($header);
        $payablePages = [];
        $grossPages = [];
        $comparisonPages = [$header];
        $partialTotals = [];
        $partialCurrencies = [];
        foreach ($pages as $index => $page) {
            $totals = $this->values($page, self::PAYABLE_FIELD);
            $gross = $this->values($page, self::GROSS_LABEL, true);
            if ($partial && ($totals !== [] || $gross !== [])) {
                $pageTotals = array_merge($totals, $gross);
                $partialTotals[] = $pageTotals;
                if ($page === $header) {
                    array_push($pageTotals, ...$this->values($header, self::PRINTED_TOTAL_LABEL, true));
                }
                $pageCurrencies = $this->values($page, self::CURRENCY_LABELS, true);
                preg_match_all('/'.self::CURRENCY_MARKER.'/u', implode("\n", $pageTotals), $markers);
                array_push($partialCurrencies, ...$pageCurrencies, ...$markers[0]);
                if ($page === $header && $pageCurrencies === [] && $markers[0] === []) {
                    // Include the currency that the header alone would supply for its unmarked amount.
                    $headerCurrency = $this->unique($this->currencyTokens($header), $this->currency(...));
                    if ($headerCurrency !== null) {
                        $partialCurrencies[] = $headerCurrency;
                    }
                }
            }
            if ($page !== $header) {
                $pageSellers = $this->sellerKeys($page);
                $pageAccounts = $this->accountKeys($page);
                if (array_diff($pageSellers, $sellers) !== [] || array_diff($pageAccounts, $accounts) !== []) {
                    return $unresolved;
                }
                if (! isset($numbered[$index])) {
                    // An unnumbered page can contradict the payee but cannot supply a continuation total.
                    continue;
                }
                if ($pageSellers === [] && ($pageAccounts !== [] || $totals !== [] || $gross !== [])) {
                    return $unresolved;
                }
                if ($pageSellers !== []) {
                    $comparisonPages[] = $page;
                }
            }
            if ($totals !== []) {
                $payablePages[] = $page;
            } elseif ($gross !== []) {
                $grossPages[] = $page;
            }
        }

        if ($partial) {
            // Other pages can contradict a partial header, but only the header can supply payment fields.
            $hasHeaderTotal = in_array($header, $payablePages, true) || in_array($header, $grossPages, true);
            $total = $this->unique(array_merge(...$partialTotals), $this->amount(...));
            $currencyConflict = count($partialTotals) > 1 && $partialCurrencies !== []
                && $this->unique($partialCurrencies, $this->currency(...)) === null;

            return ['header' => $header, 'fields' => $header, 'payment' => $hasHeaderTotal && $total !== null && ! $currencyConflict ? $header : ''];
        }

        $payablePages = $payablePages ?: $grossPages;
        $payment = $payablePages === [] || in_array($header, $payablePages, true) ? $header : implode("\n\f\n", $payablePages);

        return ['header' => $header, 'fields' => $header, 'payment' => $payment, 'comparisonPages' => $comparisonPages];
    }

    /**
     * The one company that prints its own tax registration before a labelled, differently named buyer.
     * Without a named buyer, a company at the top can be the postal addressee.
     */
    private function inferredSupplier(string $page): ?string
    {
        $header = $this->supplierHeader($page);
        $buyers = array_map($this->partyKey(...), $this->partyNames($page, self::BUYER_LABELS));
        if ($header === $page || $buyers === [] || preg_match('/(?:^|[\n\t])[ ]*(?:'.self::SELLER_LABELS.')(?=[:\h\n]|$)/iu', $page)) {
            return null;
        }
        $rows = explode("\n", $header);
        $companies = [];
        foreach ($rows as $index => $row) {
            if (! preg_match(self::COMPANY_ROW, $row, $company) || preg_match('/\b(?:bank|banka|banque|banco|sparkasse|sporite[ľl][ňn]a|spořitelna)\b/iu', $company[1])) {
                continue;
            }
            // The registration belongs to the company only up to the next company row.
            for ($next = $index + 1; $next <= $index + 8 && isset($rows[$next]) && ! preg_match(self::COMPANY_ROW, $rows[$next]); $next++) {
                // A row with a percentage is a tax rate row.
                if (! str_contains($rows[$next], '%') && preg_match(self::TAX_REGISTRATION, $rows[$next])) {
                    $companies[$this->partyKey($company[1])] = trim($company[1]);
                    break;
                }
            }
        }
        if (count($companies) !== 1 || in_array(array_key_first($companies), $buyers, true)) {
            return null;
        }

        return $this->supplierName(reset($companies));
    }

    /** @return list<string> */
    private function accountKeys(string $page): array
    {
        $accounts = $this->issuerIbans($this->supplierHeader($page));

        return array_values(array_unique(array_map(static fn (string $value): string => SupplierPaymentIban::normalize($value) ?? $value, $accounts)));
    }

    /** @return list<string> */
    private function sellerKeys(string $page): array
    {
        return array_map($this->partyKey(...), $this->partyNames($page, self::SELLER_LABELS));
    }

    private function partyKey(string $name): string
    {
        return (string) preg_replace('/[^\p{L}\p{N}]/u', '', mb_strtolower($name));
    }

    /** @return list<string> */
    private function values(string $text, string $labels, bool $lineOnly = false, bool $includeEmpty = false): array
    {
        $prefix = $lineOnly ? '(?:^|\n|\t)\h*' : '(?<![\p{L}\p{N}])';
        // Only the printed page counter may extend an invoice identifier into the next cell.
        $value = match (true) {
            $labels === self::NUMBER_LABELS => '([^\n\r\t]+?(?:\h+strana\b\h*[^\n\r\t]*)?)(?=[\n\r\t]|$)',
            $includeEmpty => '([^\n\r\t]*)',
            default => '([^\n\r\t]+)',
        };
        preg_match_all('/'.$prefix.'(?:'.$labels.')(?![\p{L}\p{N}])\h*:?[ \t]*(?:\n[ \t]*)?'.$value.'/iu', $text, $matches);

        return array_map('trim', $matches[1]);
    }

    /**
     * One invalid or conflicting candidate means the field remains unresolved.
     *
     * @param  list<string>  $values
     * @param  callable(string): ?string  $normalize
     */
    private function unique(array $values, callable $normalize): ?string
    {
        $result = [];
        foreach ($values as $value) {
            $normalized = $normalize($value);
            if ($normalized === null) {
                return null;
            }
            $result[$normalized] = true;
        }

        return count($result) === 1 ? (string) array_key_first($result) : null;
    }

    private function date(string $value): ?string
    {
        if (! preg_match('/^(?:\d{4}-\d{2}-\d{2}|\d{1,2}\.\d{1,2}\.\d{4}|\d{1,2}\/\d{1,2}\/\d{4}|'.self::ENGLISH_MONTH.' [0-9]{1,2},? (?!0000)[0-9]{4}|[0-9]{1,2} '.self::ENGLISH_MONTH.' (?!0000)[0-9]{4})$/D', trim($value))) {
            return null;
        }
        if (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/D', trim($value), $parts)) {
            $dates = [];
            foreach ([[(int) $parts[1], (int) $parts[2]], [(int) $parts[2], (int) $parts[1]]] as [$month, $day]) {
                if (checkdate($month, $day, (int) $parts[3])) {
                    $dates[sprintf('%04d-%02d-%02d', (int) $parts[3], $month, $day)] = true;
                }
            }

            return count($dates) === 1 ? (string) array_key_first($dates) : null;
        }
        foreach (['Y-m-d', 'd.m.Y', 'j.n.Y', 'F j, Y', 'F j Y', 'j F Y'] as $format) {
            $date = DateTimeImmutable::createFromFormat('!'.$format, trim($value));
            $errors = DateTimeImmutable::getLastErrors();
            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return $date->format('Y-m-d');
            }
        }

        return null;
    }

    private function amount(string $value): ?string
    {
        // Remove one currency marker. A second marker must still invalidate the amount.
        $value = trim($value);
        // "$12.00 USD" marks one currency twice.
        if (preg_match('/^([+-]?\h*)([€£$])(.*\h(?:'.self::CURRENCIES.'))$/uD', $value, $twice) && str_ends_with($twice[3], self::SYMBOL_CURRENCIES[$twice[2]])) {
            $value = $twice[1].$twice[3];
        }
        $value = trim(preg_replace('/^([+-]?)\h*(?:'.self::CURRENCY_MARKER.')\h*|\h*(?:'.self::CURRENCY_MARKER.')$/u', '$1', $value, 1));
        if (! preg_match('/^[+-]?\h*\d[\d .,\x{00a0}\x{202f}]*$/uD', $value)) {
            return null;
        }
        $value = preg_replace('/^([+-])\h+/u', '$1', $value);
        if (preg_match('/\h/u', $value) && ! preg_match('/^[+-]?\d{1,3}(?:\h+\d{3})+(?:[.,]\d{1,2})?$/uD', $value)) {
            return null;
        }
        $value = preg_replace('/\h/u', '', $value);
        $comma = strrpos($value, ',');
        $dot = strrpos($value, '.');
        if ($comma !== false && $dot !== false) {
            $decimal = $comma > $dot ? ',' : '.';
            $thousands = $decimal === ',' ? '.' : ',';
            if (! preg_match('/^[+-]?\d{1,3}(?:'.preg_quote($thousands, '/').'\d{3})+'.preg_quote($decimal, '/').'\d{1,2}$/D', $value)) {
                return null;
            }
            $value = str_replace($thousands, '', $value);
            $value = str_replace($decimal, '.', $value);
        } else {
            $value = str_replace(',', '.', $value);
        }
        if (! preg_match('/^([+-]?)(\d{1,12})(?:\.(\d{1,2}))?$/D', $value, $parts)) {
            return null;
        }
        $integer = ltrim($parts[2], '0') ?: '0';
        $fraction = str_pad($parts[3] ?? '', 2, '0');
        $sign = $parts[1] === '-' && ($integer !== '0' || $fraction !== '00') ? '-' : '';

        return $sign.$integer.'.'.$fraction;
    }

    /** @return list<string> */
    private function partyNames(string $text, string $labels): array
    {
        // Postal windows, logos and signatures can name someone other than the supplier.
        // Accept a role label only at the start of a line or cell with a separated value.
        $separator = $labels === self::BUYER_LABELS ? '|[ ]+' : '';
        preg_match_all('/(?:^|[\n\t])[ ]*(?:'.$labels.')[ ]*(?::[ \t]*(?:\n[ \t]*)?|\t+[ ]*|\n[ \t]*'.$separator.')([^\n\r\t\f]+)/iu', $text, $matches);

        $totalLabels = self::TOTAL_LABELS.'|total[ ]+amount|total|subtotal';
        $headings = $totalLabels.'|'.self::BUYER_LABELS.'|'.self::SELLER_LABELS.'|'.self::INVOICE_HEADING.'|credit\h+note|dobropis';
        $metadata = self::NUMBER_LABELS.'|'.self::ISSUE_DATE_LABELS.'|'.self::DUE_DATE_LABELS.'|'.self::DELIVERY_DATE_LABELS
            .'|'.self::TOTAL_LABELS.'|'.self::SYMBOL_LABELS.'|IBAN|BIC(?:/SWIFT)?|SWIFT|'.self::CURRENCY_WORDS.'|bank\h+details|bankov[ée]\h+spojenie';

        $structured = 'strana\h+\d+/\d+|(?:'.self::NUMBER_LABELS.')\h+[\p{L}\p{N}][\p{L}\p{N}/._-]{0,63}(?:\h+strana\b.*)?'
            .'|(?:'.self::ISSUE_DATE_LABELS.'|'.self::DUE_DATE_LABELS.'|'.self::DELIVERY_DATE_LABELS.')\h+'.self::ENGLISH_MONTH.'\h+\d.*'
            .'|(?:'.self::CURRENCY_WORDS.')\h+(?:'.self::CURRENCY_MARKER.')'
            .'|IBAN\h+[A-Z]{2}[0-9]{2}[A-Z0-9 ]+|(?:BIC(?:/SWIFT)?|SWIFT)\h+(?-i:[A-Z]{6}[A-Z0-9]{2}(?:[A-Z0-9]{3})?)';
        $names = array_map('trim', $matches[1]);

        return array_values(array_filter($names, function (string $name) use ($headings, $metadata, $structured, $totalLabels): bool {
            if (preg_match('~^(?:'.$headings.'|'.$metadata.')\h*:?$|^(?:'.$metadata.')(?:\h*:|\h+[+\-\d€])|^(?:'.$structured.')$~iuD', $name)) {
                return false;
            }

            // A company name may start with "Total" and a number.
            if (! preg_match('~^(?:'.$totalLabels.')(?:\h*:\h*|\h+)(.+)$~iuD', $name, $match)) {
                return true;
            }
            $marker = '(?:\p{Sc}|(?<!\p{L})(?:'.self::CURRENCIES.'))';
            $markedAmount = '/^[+-]?\h*(?:'.$marker.'\h*)+[+-]?\h*\d|^[+-]?\h*\d.*'.$marker.'$/uD';

            return ! preg_match($markedAmount, $match[1]) && $this->amount($match[1]) === null;
        }));
    }

    private function supplierHeader(string $text): string
    {
        return preg_split('/(?:^|[\n\t])[ ]*(?:'.self::BUYER_LABELS.')(?=[:\h\n]|$)/iu', $text, 2)[0];
    }

    private function supplierName(string $value): ?string
    {
        return $value !== '' && mb_strlen($value) <= 255 && ! preg_match('/[:\p{Cc}\p{Zl}\p{Zp}]/u', $value)
            ? $value : null;
    }

    private function invalidPdf(): never
    {
        throw ValidationException::withMessages([
            'file' => ['Could not safely read this PDF. Use an unencrypted PDF of at most 10 MiB, 25 pages and 200,000 text bytes.'],
        ]);
    }
}

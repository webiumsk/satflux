<?php

namespace App\Support\Invoicing\Pdf;

use Smalot\PdfParser\Config;
use Smalot\PdfParser\Parser;
use Smalot\PdfParser\RawData\RawDataParser;

final class ExpensePdfParser extends Parser
{
    public function __construct(Config $config)
    {
        $options = ['ignore_filter_decoding_errors' => false];
        parent::__construct($options, $config);

        $this->rawDataParser = new class($options, $config) extends RawDataParser
        {
            /** @param array<string, bool> $options */
            public function __construct(array $options, Config $config)
            {
                parent::__construct($options, $config);
                $this->filterHelper = new ExpensePdfFilter;
            }
        };
    }
}

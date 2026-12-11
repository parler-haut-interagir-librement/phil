<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay;

/**
 * An indicative price written for one locale, in parts the application's template places and words itself:
 * "about 14.62 US$, at the Bank of Canada rate of Dec 8, 2026".
 */
final readonly class FormattedIndicativePrice
{
    public function __construct(
        public string $sale,
        public string $indicative,
        public string $rateDate,
        public string $source,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace Phil\Barcode\VariableMeasure;

use Phil\Barcode\Gtin;

/**
 * What a store's own code says: the article, by its item reference and by the code with its value set to zeros —
 * the form a catalogue stores — and the price, weight, count or discount written in it, an integer at the layout's
 * decimals, never a float.
 */
final readonly class VariableMeasure
{
    /**
     * @param Gtin   $gtin          the code as it was read
     * @param Gtin   $lookup        the code with its value and price check digit set to zeros, its check digit computed
     *                              again
     * @param string $itemReference the item reference's digits
     * @param int    $value         the value, in the smallest unit of the layout's decimals: 1299 for 12.99 at two
     */
    public function __construct(
        public string $layout,
        public MeasureKind $kind,
        public Gtin $gtin,
        public Gtin $lookup,
        public string $itemReference,
        public int $value,
        public int $decimals,
    ) {
    }

    /**
     * The value with its decimal point, `12.99`, for a display or a decimal column.
     */
    public function decimal(): string
    {
        $digits = str_pad((string) $this->value, $this->decimals + 1, '0', \STR_PAD_LEFT);

        return 0 === $this->decimals ? $digits : substr($digits, 0, -$this->decimals).'.'.substr($digits, -$this->decimals);
    }
}

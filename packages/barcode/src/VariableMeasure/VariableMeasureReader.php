<?php

declare(strict_types=1);

namespace Phil\Barcode\VariableMeasure;

use Phil\Barcode\CheckDigit;
use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Exception\InvalidOption;
use Phil\Barcode\Gtin;

/**
 * Reads the price, weight or discount a store wrote in its own codes, by the layouts it uses, and writes such codes
 * for a scale or a label printer. A code no layout's prefix matches is an ordinary article: `read()` gives null.
 */
final readonly class VariableMeasureReader
{
    /** @var array<Layout> */
    private array $layouts;

    /**
     * @param Layout ...$layouts the layouts, tried in this order; the first whose length and prefix match reads
     */
    public function __construct(Layout ...$layouts)
    {
        $this->layouts = $layouts;
    }

    /**
     * What the code says, or null when no layout applies to it.
     *
     * @throws InvalidBarcode when a layout applies but the price check digit does not match the value
     */
    public function read(Gtin $gtin): ?VariableMeasure
    {
        foreach ($this->layouts as $layout) {
            $code = 13 === \strlen($layout->mask) ? $gtin->toEan13() : $gtin->toUpcA();

            if (null === $code || !\in_array(substr($code, 0, $layout->width('p')), $layout->prefixes, true)) {
                continue;
            }

            $value = $layout->part($code, 'v');

            if (0 < $layout->width('c') && (string) PriceCheckDigit::of($value) !== $layout->part($code, 'c')) {
                throw InvalidBarcode::checkDigit('value of the store code', $code, (string) PriceCheckDigit::of($value));
            }

            return new VariableMeasure($layout->name, $layout->kind, $gtin, $this->lookup($layout, $code), $layout->part($code, 'i'), (int) $value, $layout->decimals);
        }

        return null;
    }

    /**
     * The code of an article and its value, for a label.
     *
     * @param string      $itemReference the item reference, at most as many digits as the mask has `i`, zeros added
     *                                   on the left
     * @param int         $value         the value at the layout's decimals, from 0 to the largest its digits hold
     * @param string|null $prefix        one of the layout's prefixes; its first when null
     *
     * @throws InvalidOption when the item reference, the value or the prefix does not fit the layout
     */
    public function write(Layout $layout, string $itemReference, int $value, ?string $prefix = null): Gtin
    {
        $prefix ??= $layout->prefixes[0];
        $items = $layout->width('i');
        $values = $layout->width('v');

        if (!\in_array($prefix, $layout->prefixes, true)) {
            throw InvalidOption::of('prefix', "one of the layout's", '"'.$prefix.'"');
        }

        if (1 !== preg_match('/^\d{1,'.$items.'}$/D', $itemReference)) {
            throw InvalidOption::of('item reference', '1 to '.$items.' digits', '"'.$itemReference.'"');
        }

        if ($value < 0 || \strlen((string) $value) > $values) {
            throw InvalidOption::of('value', 'from 0 to '.str_repeat('9', $values), (string) $value);
        }

        $digits = str_pad((string) $value, $values, '0', \STR_PAD_LEFT);
        $body = $prefix.str_pad($itemReference, $items, '0', \STR_PAD_LEFT).(0 < $layout->width('c') ? PriceCheckDigit::of($digits) : '').$digits;

        return Gtin::fromString($body.CheckDigit::gs1($body));
    }

    /**
     * The code with its value and price check digit set to zeros.
     */
    private function lookup(Layout $layout, string $code): Gtin
    {
        $body = '';

        foreach (str_split(substr($layout->mask, 0, -1)) as $i => $role) {
            $body .= 'v' === $role || 'c' === $role ? '0' : $code[$i];
        }

        return Gtin::fromString($body.CheckDigit::gs1($body));
    }
}

<?php

declare(strict_types=1);

namespace Phil\Barcode\VariableMeasure;

use Phil\Barcode\Exception\InvalidOption;

/**
 * Where a store writes a price, a weight or a discount in its own codes — the GS1 prefixes 02 and 20 to 29 of an
 * EAN-13, number system 2 of a UPC-A — since each store, or its country's GS1 office, chooses the layout. The mask
 * names each digit of the code, left to right:
 *
 * | Letter | Digit |
 * |---|---|
 * | `p` | the prefix, one of `$prefixes` |
 * | `i` | the item reference, which the catalogue knows |
 * | `c` | the price check digit of a value of four or five digits, optional |
 * | `v` | the value |
 * | `k` | the code's own check digit, last |
 *
 * `ppiiiiicvvvvk` is an EAN-13 of prefix 2x, five digits of item, a price check digit and four digits of value;
 * `piiiiicvvvvk` the UPC-A of number system 2 most North American scales print.
 */
final readonly class Layout
{
    /**
     * @param string       $name     the layout's name, given back with what it reads
     * @param list<string> $prefixes the prefixes it applies to, each as many digits as the mask has `p`
     * @param string       $mask     the code's digits by role, twelve for a UPC-A or thirteen for an EAN-13
     * @param int          $decimals the decimals of the value: 2 for a price in cents, 3 for a weight in grams
     *
     * @throws InvalidOption when the mask, a prefix or the decimals are out of form
     */
    public function __construct(
        public string $name,
        public array $prefixes,
        public string $mask,
        public MeasureKind $kind,
        public int $decimals = 2,
    ) {
        if (1 !== preg_match('/^p+i+c?v+k$/D', $mask) || !\in_array(\strlen($mask), [12, 13], true)) {
            throw InvalidOption::of('mask of a variable-measure layout', 'twelve or thirteen letters: p, then i, an optional c, v, and k last', '"'.$mask.'"');
        }

        $values = substr_count($mask, 'v');

        if (str_contains($mask, 'c') && 4 !== $values && 5 !== $values) {
            throw InvalidOption::of('value under a price check digit', 'four or five digits', (string) $values);
        }

        $width = substr_count($mask, 'p');
        $pattern = 13 === \strlen($mask) ? '/^(?:02|2\d)/' : '/^2/';

        if ([] === $prefixes || \count($prefixes) > 20) {
            throw InvalidOption::of('prefixes of a variable-measure layout', 'from 1 to 20', (string) \count($prefixes));
        }

        foreach ($prefixes as $prefix) {
            if (1 !== preg_match('/^\d{'.$width.'}$/D', $prefix) || 1 !== preg_match($pattern, $prefix)) {
                throw InvalidOption::of('prefix of a variable-measure layout', $width.' digits, '.(13 === \strlen($mask) ? 'starting with 02 or 20 to 29' : 'starting with 2'), '"'.$prefix.'"');
            }
        }

        if ($decimals < 0 || $decimals > 6) {
            throw InvalidOption::of('decimals of a variable-measure layout', 'from 0 to 6', (string) $decimals);
        }
    }

    /**
     * The digits of a role, `i` or `v`, in a code of this layout.
     */
    public function part(string $code, string $role): string
    {
        $start = strpos($this->mask, $role);

        return false === $start ? '' : substr($code, $start, substr_count($this->mask, $role));
    }

    /**
     * The width of a role in the mask.
     */
    public function width(string $role): int
    {
        return substr_count($this->mask, $role);
    }
}

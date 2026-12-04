<?php

declare(strict_types=1);

namespace Phil\Barcode\Gs1;

use Phil\Barcode\Exception\InvalidBarcode;

/**
 * One GS1 element: an application identifier and its value, checked against the identifier's format.
 */
final readonly class Element
{
    public ApplicationIdentifier $identifier;

    /**
     * @throws InvalidBarcode when the identifier is unknown or the value is not of its format
     */
    public function __construct(
        string $identifier,
        public string $value,
    ) {
        $known = ApplicationIdentifiers::find($identifier);

        if (!$known instanceof ApplicationIdentifier) {
            throw InvalidBarcode::of('GS1 application identifier', 'one the package knows', $identifier);
        }

        $known->check($value);
        $this->identifier = $known;
    }

    /**
     * The identifier's digits.
     */
    public function code(): string
    {
        return $this->identifier->code;
    }

    /**
     * The element as people read it under the bars: `(17)261231`.
     */
    public function humanReadable(): string
    {
        return '('.$this->identifier->code.')'.$this->value;
    }

    /**
     * The value of a measure, an amount or a price with its decimal point, `1.250` for `(3103)001250`; for an amount
     * preceded by its currency, the amount alone. Null for an identifier that has no decimals.
     */
    public function decimal(): ?string
    {
        $decimals = $this->identifier->decimals;

        if (null === $decimals) {
            return null;
        }

        $digits = ltrim(substr($this->value, null === $this->currency() ? 0 : 3), '0');
        $digits = str_pad($digits, $decimals + 1, '0', \STR_PAD_LEFT);

        return 0 === $decimals ? $digits : substr($digits, 0, -$decimals).'.'.substr($digits, -$decimals);
    }

    /**
     * The ISO 4217 code of the currency of `(391n)` and `(393n)`, three digits; null for any other identifier.
     */
    public function currency(): ?string
    {
        return str_starts_with($this->identifier->code, '391') || str_starts_with($this->identifier->code, '393') ? substr($this->value, 0, 3) : null;
    }
}

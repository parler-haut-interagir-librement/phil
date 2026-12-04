<?php

declare(strict_types=1);

namespace Phil\Barcode;

use Phil\Barcode\Exception\InvalidBarcode;

/**
 * A Global Trade Item Number — GTIN-8, GTIN-12 (UPC-A), GTIN-13 (EAN-13) or GTIN-14 — normalised to its fourteen
 * digits, the form two codes are compared by and a catalogue stores, while the code as it was read stays in
 * `$scanned`: the UPC-E label and the UPC-A of the same article are equal, and each keeps its own text.
 */
final readonly class Gtin
{
    /**
     * @param string $value   the fourteen digits, zeros on the left
     * @param string $scanned the code as it was read or typed: a UPC-E keeps its eight digits
     * @param int    $length  the digits of the GTIN it was read as: 8, 12, 13 or 14
     */
    private function __construct(
        public string $value,
        public string $scanned,
        public int $length,
    ) {
    }

    /**
     * A GTIN of 8, 12, 13 or 14 digits, its check digit included.
     *
     * @throws InvalidBarcode when the text is not 8, 12, 13 or 14 digits, or its check digit is wrong
     */
    public static function fromString(string $digits): self
    {
        if (1 !== preg_match('/^(?:\d{8}|\d{12,14})$/D', $digits)) {
            throw InvalidBarcode::of('GTIN', '8, 12, 13 or 14 digits', $digits);
        }

        if (!CheckDigit::isValidGs1($digits)) {
            throw InvalidBarcode::checkDigit('GTIN', $digits, (string) CheckDigit::gs1(substr($digits, 0, -1)));
        }

        return new self(str_pad($digits, 14, '0', \STR_PAD_LEFT), $digits, \strlen($digits));
    }

    /**
     * A GTIN written without its check digit — 7, 11, 12 or 13 digits — completed with it.
     *
     * @throws InvalidBarcode when the text is not 7, 11, 12 or 13 digits
     */
    public static function complete(string $digits): self
    {
        if (1 !== preg_match('/^(?:\d{7}|\d{11,13})$/D', $digits)) {
            throw InvalidBarcode::of('GTIN without its check digit', '7, 11, 12 or 13 digits', $digits);
        }

        return self::fromString($digits.CheckDigit::gs1($digits));
    }

    /**
     * The GTIN-12 of a UPC-E label, the eight digits read kept in `$scanned`.
     *
     * @throws InvalidBarcode when the text is not a UPC-E
     */
    public static function fromUpcE(string $upcE): self
    {
        return new self('00'.UpcE::expand($upcE), $upcE, 12);
    }

    /**
     * The fourteen digits.
     */
    public function toGtin14(): string
    {
        return $this->value;
    }

    /**
     * The thirteen digits of an EAN-13, or null for a GTIN-14 whose indicator digit is not zero.
     */
    public function toEan13(): ?string
    {
        return '0' === $this->value[0] ? substr($this->value, 1) : null;
    }

    /**
     * The twelve digits of a UPC-A, or null when the GTIN does not start with two zeros.
     */
    public function toUpcA(): ?string
    {
        return str_starts_with($this->value, '00') ? substr($this->value, 2) : null;
    }

    /**
     * The eight digits of a UPC-E, or null when the UPC-A has no zero-suppressed form.
     */
    public function toUpcE(): ?string
    {
        $upcA = $this->toUpcA();

        return null === $upcA ? null : UpcE::compress($upcA);
    }

    /**
     * The eight digits of an EAN-8, for a GTIN read as one; null otherwise, a GTIN-12 with leading zeros being
     * another number.
     */
    public function toEan8(): ?string
    {
        return 8 === $this->length ? substr($this->value, 6) : null;
    }

    /**
     * Whether the two are the same article, whatever form each was read in.
     */
    public function equals(self $other): bool
    {
        return $this->value === $other->value;
    }

    /**
     * Whether the number is kept for use inside a company or a store — GS1 prefixes 02 and 20 to 29 of an EAN-13,
     * number system 2 of a UPC-A, an EAN-8 starting with 0 or 2 — where the store chooses what the digits mean, a
     * price or a weight among them.
     */
    public function isRestrictedCirculation(): bool
    {
        if (8 === $this->length) {
            return '0' === $this->value[6] || '2' === $this->value[6];
        }

        return '0' === $this->value[0] && ('02' === substr($this->value, 1, 2) || '2' === $this->value[1]);
    }
}

<?php

declare(strict_types=1);

namespace Phil\Barcode;

use Phil\Barcode\Exception\InvalidBarcode;

/**
 * An International Standard Book Number, ISBN-10 or ISBN-13, written with or without hyphens, spaces and an `ISBN`
 * label. The text entered stays in `$entered`; the thirteen digits printed in the EAN-13 under it are `$isbn13`. An
 * ISBN-10 loses its own check character on the way, the EAN-13 computing another: `checkDigitChanged()` says so, for
 * a notice that shows both.
 */
final readonly class Isbn
{
    private function __construct(
        public string $entered,
        public string $isbn13,
        public ?string $isbn10,
    ) {
    }

    /**
     * @throws InvalidBarcode when the text is no ISBN-10 or ISBN-13, or its check character is wrong
     */
    public static function fromString(string $text): self
    {
        $entered = trim($text);
        $compact = strtoupper((string) preg_replace('/^ISBN(?:-1[03])?:?\s*|[\s-]/i', '', $entered));

        // The spaces are gone: no line feed is left to end the text.
        if (1 === preg_match('/^\d{9}[\dX]$/', $compact)) {
            $check = CheckDigit::isbn10(substr($compact, 0, 9));

            if ($check !== $compact[9]) {
                throw InvalidBarcode::checkDigit('ISBN-10', $entered, $check);
            }

            $twelve = '978'.substr($compact, 0, 9);

            return new self($entered, $twelve.CheckDigit::gs1($twelve), $compact);
        }

        if (1 !== preg_match('/^97[89]\d{10}$/', $compact)) {
            throw InvalidBarcode::of('ISBN', 'ten characters, the last a digit or X, or thirteen digits starting with 978 or 979', $entered);
        }

        if (!CheckDigit::isValidGs1($compact)) {
            throw InvalidBarcode::checkDigit('ISBN-13', $entered, (string) CheckDigit::gs1(substr($compact, 0, 12)));
        }

        return new self($entered, $compact, str_starts_with($compact, '978') ? substr($compact, 3, 9).CheckDigit::isbn10(substr($compact, 3, 9)) : null);
    }

    /**
     * The GTIN of the EAN-13 printed on the book, its text the ISBN-13.
     */
    public function toGtin(): Gtin
    {
        return Gtin::fromString($this->isbn13);
    }

    /**
     * Whether the last character of the ISBN-13 differs from the one entered: an ISBN-10 whose check character is
     * not the one the EAN-13 computes.
     */
    public function checkDigitChanged(): bool
    {
        // An X, in either case, is never the last digit of an EAN-13.
        $last = substr((string) preg_replace('/[\s-]/', '', $this->entered), -1);

        return $last !== $this->isbn13[12];
    }
}

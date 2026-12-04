<?php

declare(strict_types=1);

namespace Phil\Barcode\Scanner;

use Phil\Barcode\CheckDigit;
use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Exception\InvalidOption;
use Phil\Barcode\Gs1\DigitalLink;
use Phil\Barcode\Gs1\ElementString;
use Phil\Barcode\Gtin;
use Phil\Barcode\Isbn;
use Phil\Barcode\Symbology;
use Phil\Barcode\UpcE;

/**
 * Reads what a handheld scanner types as a keyboard: the prefix and suffix the scanner is set to add are taken off,
 * the character it types for the group separator is made one, and the symbology is read from the AIM identifier
 * the scanner may send first (`]E0`, `]E4`, `]C0`, `]C1`, `]Q1`, `]d2`…), or else from the code itself:
 *
 * - a web address that carries GS1 elements is a GS1 Digital Link, read from a QR code;
 * - a code that holds the group separator, or starts with a bracketed identifier, is GS1-128;
 * - thirteen digits are an EAN-13, an ISBN-13 when they start with 978, or 979 but not 9790;
 * - twelve digits are a UPC-A, ten an ISBN-10, eight an EAN-8 when their check digit is an EAN-8's, else a UPC-E;
 * - any other text of ASCII is a Code 128.
 *
 * Without an AIM identifier, digits whose check digit is wrong are read as a Code 128, which carries no check digit
 * of its own; with one, they are refused.
 */
final readonly class ScannerInput
{
    /** The longest text read, in bytes. */
    public const int MAX_LENGTH = 512;

    private const array AIM = [
        'E0' => Symbology::Ean13, 'E3' => Symbology::Ean13, 'E4' => Symbology::Ean8,
        'C0' => Symbology::Code128, 'C1' => Symbology::Gs1128, 'C2' => Symbology::Code128, 'C4' => Symbology::Code128,
    ];

    /** The AIM identifiers of GS1 Data Matrix, GS1 QR code, GS1 DataBar and GS1 DotCode, whose data is GS1. */
    private const array GS1_2D = [']d2', ']Q3', ']e0', ']J1'];

    /**
     * @param string $prefix         what the scanner types before each code
     * @param string $suffix         what it types after, often a carriage return
     * @param string $groupSeparator what it types for the group separator, when it cannot type byte 0x1D
     */
    public function __construct(
        private string $prefix = '',
        private string $suffix = '',
        private string $groupSeparator = ElementString::SEPARATOR,
    ) {
        foreach (['prefix' => $prefix, 'suffix' => $suffix] as $name => $value) {
            if (\strlen($value) > 16) {
                throw InvalidOption::of('scanner '.$name, 'at most 16 bytes', \strlen($value).' bytes');
            }
        }

        if ('' === $groupSeparator || \strlen($groupSeparator) > 4 || 1 === preg_match('/[0-9A-Za-z]/', $groupSeparator)) {
            throw InvalidOption::of('stand-in for the group separator', '1 to 4 characters that are neither digits nor letters', \strlen($groupSeparator).' bytes');
        }
    }

    /**
     * @throws InvalidBarcode when the text is empty once the prefix and suffix are taken off, longer than 512 bytes,
     *                        not ASCII, or not of the symbology its AIM identifier announces
     */
    public function read(string $raw): Scan
    {
        if (\strlen($raw) > self::MAX_LENGTH) {
            throw InvalidBarcode::of('scanned text', 'at most '.self::MAX_LENGTH.' bytes', \strlen($raw).' bytes');
        }

        $code = $raw;

        if ('' !== $this->prefix && str_starts_with($code, $this->prefix)) {
            $code = substr($code, \strlen($this->prefix));
        }

        if ('' !== $this->suffix && str_ends_with($code, $this->suffix)) {
            $code = substr($code, 0, -\strlen($this->suffix));
        }

        $code = str_replace($this->groupSeparator, ElementString::SEPARATOR, $code);
        $identifier = null;

        if (1 === preg_match('/^\][A-Za-z][0-9A-Za-z]/', $code)) {
            $identifier = substr($code, 0, 3);
            $code = substr($code, 3);
        }

        if ('' === $code || 1 !== preg_match('/^[\x00-\x7F]+$/', $code)) {
            throw InvalidBarcode::of('scanned code', 'one or more characters of ASCII', $raw);
        }

        return null === $identifier ? $this->guess($raw, $code) : $this->announced($raw, $code, $identifier);
    }

    private function announced(string $raw, string $code, string $identifier): Scan
    {
        $symbology = self::AIM[substr($identifier, 1)] ?? null;

        if (Symbology::Ean13 === $symbology || Symbology::Ean8 === $symbology) {
            return $this->digits($raw, $code, $identifier) ?? throw InvalidBarcode::of('code announced as EAN/UPC', 'digits of an EAN-13, a UPC-A, an EAN-8 or a UPC-E', $code);
        }

        if (Symbology::Code128 === $symbology) {
            return new Scan($raw, $code, Symbology::Code128, $identifier);
        }

        if (Symbology::Gs1128 === $symbology || \in_array($identifier, self::GS1_2D, true)) {
            $elements = ElementString::fromData($code);

            return new Scan($raw, $code, $symbology, $identifier, $elements->gtin(), elements: $elements);
        }

        return $this->guess($raw, $code, $identifier);
    }

    private function guess(string $raw, string $code, ?string $identifier = null): Scan
    {
        // Only an address of the web reads as a Digital Link: the prefix spares the other codes a parse.
        if (str_starts_with(strtolower($code), 'http') && DigitalLink::isDigitalLink($code)) {
            $link = DigitalLink::fromString($code);

            return new Scan($raw, $code, null, $identifier, $link->gtin(), elements: $link->elements);
        }

        if (str_contains($code, ElementString::SEPARATOR) || str_starts_with($code, '(')) {
            try {
                $elements = ElementString::parse($code);

                return new Scan($raw, $elements->data(), Symbology::Gs1128, $identifier, $elements->gtin(), elements: $elements);
            } catch (InvalidBarcode) {
                // Not GS1 after all: a Code 128 may hold brackets and separators.
            }
        }

        if (1 === preg_match('/^\d{9}[\dX]$/D', $code) && CheckDigit::isbn10(substr($code, 0, 9)) === $code[9]) {
            $isbn = Isbn::fromString($code);

            return new Scan($raw, $code, Symbology::Isbn10, $identifier, $isbn->toGtin(), $isbn);
        }

        $scan = null === $identifier ? $this->digits($raw, $code, null) : null;

        return $scan ?? new Scan($raw, $code, null === $identifier ? Symbology::Code128 : null, $identifier);
    }

    /**
     * The scan of the digits of an EAN/UPC, or null when they are none.
     */
    private function digits(string $raw, string $code, ?string $identifier): ?Scan
    {
        // A check digit is only ever valid on digits: the GS1 check refuses anything else.
        $length = \strlen($code);

        if (8 === $length && !CheckDigit::isValidGs1($code)) {
            return $this->upcE($raw, $code, $identifier);
        }

        if (!\in_array($length, [8, 12, 13], true) || !CheckDigit::isValidGs1($code)) {
            return null;
        }

        $gtin = Gtin::fromString($code);

        if (13 === $length && 1 === preg_match('/^97(?:8|9[1-9])/', $code)) {
            return new Scan($raw, $code, Symbology::Isbn13, $identifier, $gtin, Isbn::fromString($code));
        }

        // A scanner may send the UPC-A it read as the thirteen digits of its EAN-13, a zero first.
        $symbology = match ($length) {
            8 => Symbology::Ean8,
            12 => Symbology::UpcA,
            default => Symbology::Ean13,
        };

        return new Scan($raw, $code, $symbology, $identifier, $gtin);
    }

    private function upcE(string $raw, string $code, ?string $identifier): ?Scan
    {
        try {
            UpcE::expand($code);
        } catch (InvalidBarcode) {
            return null;
        }

        return new Scan($raw, $code, Symbology::UpcE, $identifier, Gtin::fromUpcE($code));
    }
}

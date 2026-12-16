<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Domain\ValueObject;

use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Gtin;
use Phil\Barcode\Isbn;
use Phil\CommerceCatalogBundle\Domain\Product\ProductCodeKind;
use Phil\DddBundle\Domain\Exception\InvalidValue;

/**
 * An EAN, a UPC or an ISBN of a product, its check digit verified by `phil/barcode`. `$text` is the form the catalogue
 * keeps and shows — the EAN's 13 or 8 digits, the UPC-A of a UPC-E, the ISBN-13 of an ISBN-10 —, and `$gtin` the
 * fourteen digits a scan is compared with, so that the EAN-13 `0036000291452` and the UPC-A `036000291452` are one.
 */
final readonly class ProductCode
{
    private function __construct(
        public ProductCodeKind $kind,
        public string $text,
        public Gtin $gtin,
    ) {
    }

    /**
     * @throws InvalidValue when the text is no EAN-13 or EAN-8, spaces and hyphens aside, or its check digit is wrong
     */
    public static function ean(string $text): self
    {
        $digits = self::digits($text);

        if (!\in_array(\strlen($digits), [8, 13], true)) {
            throw InvalidValue::because(\sprintf('"%s" is no EAN: 13 or 8 digits.', $text));
        }

        $gtin = self::gtin(static fn (): Gtin => Gtin::fromString($digits), $text);

        return new self(ProductCodeKind::Ean, $digits, $gtin);
    }

    /**
     * A UPC-A of twelve digits, or the eight of a UPC-E, kept as its UPC-A.
     *
     * @throws InvalidValue when the text is no UPC-A or UPC-E, spaces and hyphens aside, or its check digit is wrong
     */
    public static function upc(string $text): self
    {
        $digits = self::digits($text);

        $gtin = self::gtin(static fn (): Gtin => match (\strlen($digits)) {
            12 => Gtin::fromString($digits),
            8 => Gtin::fromUpcE($digits),
            default => throw InvalidBarcode::of('UPC', 'twelve digits, or the eight of a UPC-E', $text),
        }, $text);

        return new self(ProductCodeKind::Upc, (string) $gtin->toUpcA(), $gtin);
    }

    /**
     * An ISBN-10 or ISBN-13, with or without hyphens, spaces and an `ISBN` label, kept as its ISBN-13.
     *
     * @throws InvalidValue when the text is no ISBN or its check character is wrong
     */
    public static function isbn(string $text): self
    {
        try {
            $isbn = Isbn::fromString($text);
        } catch (InvalidBarcode $invalidBarcode) {
            throw self::invalid($text, $invalidBarcode);
        }

        return new self(ProductCodeKind::Isbn, $isbn->isbn13, $isbn->toGtin());
    }

    public static function of(ProductCodeKind $kind, string $text): self
    {
        return match ($kind) {
            ProductCodeKind::Ean => self::ean($text),
            ProductCodeKind::Upc => self::upc($text),
            ProductCodeKind::Isbn => self::isbn($text),
        };
    }

    /**
     * Reads a code as `$text` keeps it; `null` for none, or for a stored text no longer readable.
     */
    public static function read(ProductCodeKind $kind, ?string $stored): ?self
    {
        try {
            return null === $stored ? null : self::of($kind, $stored);
        } catch (InvalidValue) {
            return null;
        }
    }

    /**
     * The texts of a product's codes by kind, as the catalogue stores them; `null` for none.
     *
     * @return non-empty-array<string, string>|null
     *
     * @throws InvalidValue when two codes are of one kind
     */
    public static function byKind(self ...$codes): ?array
    {
        $byKind = [];

        foreach ($codes as $code) {
            if (isset($byKind[$code->kind->value])) {
                throw InvalidValue::because(\sprintf('A product takes one %s at most.', strtoupper($code->kind->value)));
            }

            $byKind[$code->kind->value] = $code->text;
        }

        return [] === $byKind ? null : $byKind;
    }

    private static function digits(string $text): string
    {
        return str_replace([' ', '-'], '', trim($text));
    }

    /**
     * @param callable(): Gtin $read
     */
    private static function gtin(callable $read, string $text): Gtin
    {
        try {
            return $read();
        } catch (InvalidBarcode $invalidBarcode) {
            throw self::invalid($text, $invalidBarcode);
        }
    }

    private static function invalid(string $text, InvalidBarcode $invalid): InvalidValue
    {
        return InvalidValue::because(\sprintf('"%s" is not a valid code: %s', $text, $invalid->getMessage()));
    }
}

<?php

declare(strict_types=1);

namespace Phil\Barcode\Gs1;

use Phil\Barcode\CheckDigit;
use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Gtin;
use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;

/**
 * A GS1 Digital Link: a web address, read from a QR code, that carries GS1 elements — the GTIN as the first pair of
 * path segments, `/01/09506000134352`, its qualifiers (`22`, `10`, `21`) as the next pairs, and other elements as
 * numeric keys of the query, `?17=261231`. The path may start with segments of the publisher's own, which are
 * skipped up to the first primary key. The convenience names `gtin`, `cpv`, `lot` and `ser` are read as `01`,
 * `22`, `10` and `21`. A GTIN of 8, 12 or 13 digits is padded to fourteen, as GS1 asks.
 *
 * The address is read by phil/url, by the WHATWG URL Standard: a host that is an IP address, a user name or a
 * password is refused there.
 */
final readonly class DigitalLink
{
    /** The identifiers a Digital Link may start its path with. */
    private const array PRIMARY_KEYS = ['00', '01', '253', '255', '401', '402', '414', '417', '8003', '8004', '8006', '8017', '8018'];

    /** The convenience names some links still carry. */
    private const array NAMES = ['gtin' => '01', 'cpv' => '22', 'lot' => '10', 'ser' => '21'];

    private function __construct(
        public Url $url,
        public ElementString $elements,
    ) {
    }

    /**
     * @throws InvalidBarcode when the text is no web address, or carries no GS1 primary key, or an element out of its
     *                        format
     */
    public static function fromString(string $text): self
    {
        try {
            $url = Url::fromString($text);
        } catch (InvalidUrl) {
            throw InvalidBarcode::of('GS1 Digital Link', 'a web address', $text);
        }

        $segments = array_map(rawurldecode(...), $url->segments());
        $codes = array_map(static fn (string $segment): string => self::NAMES[$segment] ?? $segment, $segments);
        $start = \count($codes);

        foreach ($codes as $i => $code) {
            if (\in_array($code, self::PRIMARY_KEYS, true)) {
                $start = $i;

                break;
            }
        }

        // From the primary key on, the path is pairs of an identifier and its value.
        $codes = \array_slice($codes, $start);
        $values = \array_slice($segments, $start);

        if ([] === $codes || 0 !== \count($codes) % 2) {
            throw InvalidBarcode::of('GS1 Digital Link', 'a primary key and its value, then pairs of identifiers and values in its path', $text);
        }

        $elements = [];

        foreach (array_chunk($codes, 2) as $pair => [$code]) {
            $value = $values[2 * $pair + 1];
            $elements[] = new Element($code, '01' === $code ? self::gtin14($value) : $value);
        }

        foreach (self::query($url->query) as [$code, $value]) {
            $elements[] = new Element($code, $value);
        }

        return new self($url, ElementString::of(...$elements));
    }

    /**
     * Whether the text is a web address that reads as a Digital Link.
     */
    public static function isDigitalLink(string $text): bool
    {
        try {
            self::fromString($text);

            return true;
        } catch (InvalidBarcode) {
            return false;
        }
    }

    /**
     * The GTIN the link names, or null when its primary key is another.
     */
    public function gtin(): ?Gtin
    {
        return $this->elements->gtin();
    }

    /**
     * A GTIN of 8, 12, 13 or 14 digits written with fourteen; anything else is left for the element to refuse.
     */
    private static function gtin14(string $value): string
    {
        return \in_array(\strlen($value), [8, 12, 13], true) && CheckDigit::isValidGs1($value) ? str_pad($value, 14, '0', \STR_PAD_LEFT) : $value;
    }

    /**
     * The elements of the query: its keys of two to four digits, other keys being the publisher's own.
     *
     * @return list<array{string, string}>
     */
    private static function query(?string $query): array
    {
        $elements = [];

        foreach (explode('&', $query ?? '') as $pair) {
            [$key, $value] = explode('=', $pair, 2) + [1 => ''];

            // The URL Standard drops a line feed from an address: none ends a key.
            if (1 === preg_match('/^\d{2,4}$/', $key)) {
                $elements[] = [$key, rawurldecode($value)];
            }
        }

        return $elements;
    }
}

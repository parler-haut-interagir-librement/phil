<?php

declare(strict_types=1);

namespace Phil\Barcode\Gs1;

use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Exception\InvalidOption;
use Phil\Barcode\Gtin;

/**
 * The GS1 elements of a code, in their order, in either of their two forms: the legend people read under the bars,
 * `(01)09506000134352(17)261231(10)ABC123`, and the data a scanner sends, where FNC1 — the group separator, byte
 * 0x1D — ends each element of variable length that another follows. Each element is checked against its
 * identifier's format, and an identifier appears once.
 */
final readonly class ElementString
{
    /** The group separator a scanner sends for FNC1. */
    public const string SEPARATOR = "\x1D";

    /** The longest text read, in bytes. */
    public const int MAX_LENGTH = 512;

    /** The most elements in one code. */
    public const int MAX_ELEMENTS = 32;

    /**
     * @param list<Element> $elements
     */
    private function __construct(
        public array $elements,
    ) {
    }

    /**
     * @throws InvalidOption  when no element is given, or more than 32
     * @throws InvalidBarcode when an identifier appears twice
     */
    public static function of(Element ...$elements): self
    {
        $elements = array_values($elements);

        if ([] === $elements || \count($elements) > self::MAX_ELEMENTS) {
            throw InvalidOption::of('number of GS1 elements', 'from 1 to '.self::MAX_ELEMENTS, (string) \count($elements));
        }

        $seen = [];

        foreach ($elements as $element) {
            if (isset($seen[$element->code()])) {
                throw InvalidBarcode::of('GS1 elements', 'each identifier once', '('.$element->code().') twice');
            }

            $seen[$element->code()] = $element->code();
        }

        return new self($elements);
    }

    /**
     * The elements of a legend, when the text starts with `(`, or else of the data a scanner sent.
     *
     * @throws InvalidBarcode when the text is no GS1 element string
     */
    public static function parse(string $text): self
    {
        return str_starts_with(ltrim($text), '(') ? self::fromHumanReadable($text) : self::fromData($text);
    }

    /**
     * The elements of a legend: each identifier between brackets, its value up to the next bracketed identifier the
     * package knows; spaces around a value are dropped, GS1 values holding none.
     *
     * @throws InvalidBarcode when the text is no legend of known identifiers and valid values
     */
    public static function fromHumanReadable(string $legend): self
    {
        $text = trim($legend);
        self::checkLength($text);
        preg_match_all('/\((\d{2,4})\)/', $text, $matches, \PREG_OFFSET_CAPTURE);
        $starts = [];

        foreach ($matches[1] as $i => [$code]) {
            if (ApplicationIdentifiers::find($code) instanceof ApplicationIdentifier) {
                $starts[] = [$code, $matches[0][$i][1], $matches[0][$i][1] + \strlen($matches[0][$i][0])];
            }
        }

        if ([] === $starts || 0 !== $starts[0][1]) {
            throw InvalidBarcode::of('GS1 legend', 'bracketed application identifiers, each followed by its value', $legend);
        }

        $elements = [];

        foreach ($starts as $i => [$code, , $from]) {
            $to = $starts[$i + 1][1] ?? \strlen($text);
            $elements[] = new Element($code, trim(substr($text, $from, $to - $from)));
        }

        return self::of(...$elements);
    }

    /**
     * The elements of the data a scanner sent: a symbology identifier such as `]C1` and a leading FNC1 are skipped;
     * an element whose length GS1 fixes ends at that length, any other at the next FNC1 or at the end.
     *
     * @throws InvalidBarcode when the data holds an unknown identifier or a value out of its format
     */
    public static function fromData(string $data): self
    {
        self::checkLength($data);
        $text = (string) preg_replace('/^\][A-Za-z]\d/', '', $data);
        $text = ltrim($text, self::SEPARATOR);

        $length = \strlen($text);
        $offset = 0;
        $elements = [];

        if (0 === $length) {
            throw InvalidBarcode::of('GS1 data', 'at least one element', $data);
        }

        while ($offset < $length) {
            $identifier = ApplicationIdentifiers::at($text, $offset);

            if (!$identifier instanceof ApplicationIdentifier) {
                throw InvalidBarcode::of('GS1 data', 'elements of known application identifiers', substr($text, $offset));
            }

            $offset += \strlen($identifier->code);

            if ($identifier->isPredefinedLength()) {
                $value = substr($text, $offset, $identifier->maxLength);
                $offset += \strlen($value);
                $offset += self::SEPARATOR === ($text[$offset] ?? '') ? 1 : 0;
            } else {
                $end = strpos($text, self::SEPARATOR, $offset);
                $value = substr($text, $offset, false === $end ? null : $end - $offset);
                $offset = false === $end ? $length : $end + 1;
            }

            $elements[] = new Element($identifier->code, $value);
        }

        return self::of(...$elements);
    }

    /**
     * Whether a printed legend and the data of the bars carry the same elements with the same values, in whatever
     * order: a lot moved from the end to the middle still matches. False when either cannot be read.
     */
    public static function legendMatches(string $legend, string $data): bool
    {
        try {
            return self::fromHumanReadable($legend)->sameElementsAs(self::fromData($data));
        } catch (InvalidBarcode) {
            return false;
        }
    }

    /**
     * The identifiers whose value of variable length may have swallowed the elements after it, their FNC1 lost on
     * the way — a scanner set to drop the group separator, data typed by hand —: the end of the value reads as elements
     * of identifiers the code lacks, and what remains is still a value of its own identifier. A warning to show
     * before the code is used, never a refusal: the batch `ABC17261231` is as valid as `ABC` followed by `(17)261231`.
     *
     * @return list<string> the identifiers' digits, in the order of the elements
     */
    public function suspectedLostSeparators(): array
    {
        $suspects = [];

        foreach ($this->elements as $element) {
            if (!$element->identifier->isPredefinedLength() && $this->hidesElements($element)) {
                $suspects[] = $element->code();
            }
        }

        return $suspects;
    }

    /**
     * The data the bars carry, without the leading FNC1 of the symbol: an FNC1 after each element of variable length
     * that another follows.
     */
    public function data(): string
    {
        $data = '';
        $last = \count($this->elements) - 1;

        foreach ($this->elements as $i => $element) {
            $data .= $element->code().$element->value;

            if ($i < $last && !$element->identifier->isPredefinedLength()) {
                $data .= self::SEPARATOR;
            }
        }

        return $data;
    }

    /**
     * The legend people read: `(01)09506000134352(10)ABC123`.
     */
    public function humanReadable(): string
    {
        return implode('', array_map(static fn (Element $element): string => $element->humanReadable(), $this->elements));
    }

    /**
     * The element of an identifier, or null when the code has none.
     */
    public function element(string $code): ?Element
    {
        foreach ($this->elements as $element) {
            if ($element->code() === $code) {
                return $element;
            }
        }

        return null;
    }

    /**
     * The value of an identifier, or null when the code has none.
     */
    public function get(string $code): ?string
    {
        return $this->element($code)?->value;
    }

    /**
     * The GTIN of the trade item, `(01)`, or of the items a logistic unit contains, `(02)`; null when there is neither.
     */
    public function gtin(): ?Gtin
    {
        $value = $this->get('01') ?? $this->get('02');

        return null === $value ? null : Gtin::fromString($value);
    }

    /**
     * Whether both hold the same identifiers with the same values, in whatever order.
     */
    public function sameElementsAs(self $other): bool
    {
        return $this->map() === $other->map();
    }

    /**
     * @return array<string, string>
     */
    private function map(): array
    {
        $map = [];

        foreach ($this->elements as $element) {
            $map[$element->code()] = $element->value;
        }

        ksort($map, \SORT_STRING);

        return $map;
    }

    private function hidesElements(Element $element): bool
    {
        for ($split = 1, $length = \strlen($element->value); $split < $length; ++$split) {
            try {
                $element->identifier->check(substr($element->value, 0, $split));
                $hidden = self::fromData(substr($element->value, $split));
            } catch (InvalidBarcode) {
                continue;
            }

            if (array_all($hidden->elements, fn (Element $found): bool => !$this->element($found->code()) instanceof Element)) {
                return true;
            }
        }

        return false;
    }

    private static function checkLength(string $text): void
    {
        if (\strlen($text) > self::MAX_LENGTH) {
            throw InvalidBarcode::of('GS1 text', 'at most '.self::MAX_LENGTH.' bytes', \strlen($text).' bytes');
        }
    }
}

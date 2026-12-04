<?php

declare(strict_types=1);

namespace Phil\Barcode;

use Phil\Barcode\Encoding\Code128Encoder;
use Phil\Barcode\Encoding\EanUpcEncoder;
use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\Gs1\ElementString;

/**
 * A linear code ready to draw: its modules, `1` for a dark one, the guard bars that reach into the legend, and the
 * legend itself, each piece placed in modules. A renderer only scales it.
 */
final readonly class Barcode
{
    /** The most characters of a Code 128, FNC1 included. */
    public const int MAX_CODE128 = 128;

    /** The most data characters of a GS1-128, FNC1 separators included, as GS1 limits it. */
    public const int MAX_GS1_128 = 48;

    /**
     * @param string         $data    what the bars carry: the digits of an EAN/UPC, the text of a Code 128, the GS1
     *                                data of a GS1-128 with FNC1 written as the group separator
     * @param string         $modules the modules, `1` for dark
     * @param string         $guards  as long as the modules, `1` where a bar reaches down into the legend
     * @param list<TextSpan> $legend
     */
    private function __construct(
        public Symbology $symbology,
        public string $data,
        public string $modules,
        public string $guards,
        public array $legend,
    ) {
    }

    /**
     * The code of a symbology for the data given:
     *
     * - EAN-13, EAN-8 and UPC-A: the digits with or without their check digit;
     * - UPC-E: its eight digits, or seven without the check digit, or the UPC-A it suppresses the zeros of;
     * - ISBN-10 and ISBN-13: the ISBN as written, hyphens allowed;
     * - Code 128: up to 128 characters of ASCII;
     * - GS1-128: the legend, `(01)…(10)…`, or the data with FNC1 written as the group separator.
     *
     * @throws InvalidBarcode when the data does not fit the symbology
     */
    public static function of(Symbology $symbology, string $data): self
    {
        return match ($symbology) {
            Symbology::Ean13 => self::ean13(self::digits($data, 13, 'EAN-13')),
            Symbology::Ean8 => self::ean8(self::digits($data, 8, 'EAN-8')),
            Symbology::UpcA => self::upcA(self::digits($data, 12, 'UPC-A')),
            Symbology::UpcE => self::upcE($data),
            Symbology::Isbn10, Symbology::Isbn13 => self::isbn($symbology, Isbn::fromString($data)),
            Symbology::Code128 => self::code128($data),
            Symbology::Gs1128 => self::gs1128(ElementString::parse($data)),
        };
    }

    /**
     * The width of the code in modules, quiet zones left out.
     */
    public function width(): int
    {
        return \strlen($this->modules);
    }

    /**
     * The legend in one line: the digits of an EAN/UPC run together, the text of a Code 128, the legend of a
     * GS1-128, the `ISBN` line of a book.
     */
    public function text(): string
    {
        $text = '';

        foreach ($this->legend as $span) {
            if ($span->above) {
                return $span->text;
            }

            $text .= $span->text;
        }

        return $text;
    }

    /**
     * What a screen reader announces: the symbology's name and the legend, `EAN-13 4006381333931`; the `ISBN`
     * line alone for a book.
     */
    public function description(): string
    {
        return Symbology::Isbn10 === $this->symbology || Symbology::Isbn13 === $this->symbology ? $this->text() : $this->symbology->label().' '.$this->text();
    }

    private static function digits(string $data, int $length, string $name): string
    {
        if (1 === preg_match('/^\d{'.($length - 1).'}$/D', $data)) {
            return $data.CheckDigit::gs1($data);
        }

        if (1 !== preg_match('/^\d{'.$length.'}$/D', $data)) {
            throw InvalidBarcode::of($name, ($length - 1).' or '.$length.' digits', $data);
        }

        if (!CheckDigit::isValidGs1($data)) {
            throw InvalidBarcode::checkDigit($name, $data, (string) CheckDigit::gs1(substr($data, 0, -1)));
        }

        return $data;
    }

    /**
     * @param list<TextSpan> $above
     */
    private static function ean13(string $digits, Symbology $symbology = Symbology::Ean13, array $above = []): self
    {
        $legend = [...$above, new TextSpan($digits[0], -6.0)];

        for ($i = 1; $i <= 12; ++$i) {
            $legend[] = new TextSpan($digits[$i], ($i <= 6 ? 3 + 7 * ($i - 1) : 50 + 7 * ($i - 7)) + 3.5);
        }

        return new self($symbology, $digits, EanUpcEncoder::ean13($digits), self::guards(3, 42, 5, 42, 3), $legend);
    }

    private static function ean8(string $digits): self
    {
        $legend = [];

        for ($i = 0; $i < 8; ++$i) {
            $legend[] = new TextSpan($digits[$i], ($i < 4 ? 3 + 7 * $i : 36 + 7 * ($i - 4)) + 3.5);
        }

        return new self(Symbology::Ean8, $digits, EanUpcEncoder::ean8($digits), self::guards(3, 28, 5, 28, 3), $legend);
    }

    private static function upcA(string $digits): self
    {
        $legend = [new TextSpan($digits[0], -5.0)];

        for ($i = 1; $i <= 10; ++$i) {
            $legend[] = new TextSpan($digits[$i], ($i <= 5 ? 10 + 7 * ($i - 1) : 50 + 7 * ($i - 6)) + 3.5);
        }

        $legend[] = new TextSpan($digits[11], 100.0);

        // The bars of the first and last digits reach down with the guards, the digits themselves set outside.
        return new self(Symbology::UpcA, $digits, EanUpcEncoder::ean13('0'.$digits), self::guards(10, 35, 5, 35, 10), $legend);
    }

    private static function upcE(string $data): self
    {
        // Seven characters are a UPC-E without its check digit, twelve the UPC-A it stands for: each reader checks
        // its own digits.
        $digits = match (\strlen($data)) {
            7 => UpcE::complete($data),
            12 => UpcE::compress($data) ?? throw InvalidBarcode::of('UPC-A of a UPC-E', 'one whose zeros a UPC-E can suppress', $data),
            default => $data,
        };
        UpcE::expand($digits);
        $legend = [new TextSpan($digits[0], -5.0)];

        for ($i = 1; $i <= 6; ++$i) {
            $legend[] = new TextSpan($digits[$i], 3 + 7 * ($i - 1) + 3.5);
        }

        $legend[] = new TextSpan($digits[7], 55.0);

        return new self(Symbology::UpcE, $digits, EanUpcEncoder::upcE($digits), self::guards(3, 42, 6), $legend);
    }

    private static function isbn(Symbology $symbology, Isbn $isbn): self
    {
        $line = 'ISBN '.(Symbology::Isbn10 === $symbology && null !== $isbn->isbn10 ? $isbn->isbn10 : $isbn->isbn13);

        return self::ean13($isbn->isbn13, $symbology, [new TextSpan($line, 47.5, true)]);
    }

    private static function code128(string $data): self
    {
        // A line feed is a character of ASCII too: no pattern flag spares the last one.
        if ('' === $data || \strlen($data) > self::MAX_CODE128 || 1 !== preg_match('/^[\x00-\x7F]+$/', $data)) {
            throw InvalidBarcode::of('Code 128 text', '1 to '.self::MAX_CODE128.' characters of ASCII', $data);
        }

        $modules = Code128Encoder::modules(Code128Encoder::symbols(array_map(\ord(...), str_split($data))));
        $text = (string) preg_replace('/[\x00-\x1F\x7F]/', ' ', $data);

        return new self(Symbology::Code128, $data, $modules, str_repeat('0', \strlen($modules)), [new TextSpan($text, \strlen($modules) / 2)]);
    }

    private static function gs1128(ElementString $elements): self
    {
        $data = $elements->data();

        if (\strlen($data) > self::MAX_GS1_128) {
            throw InvalidBarcode::of('GS1-128 data', 'at most '.self::MAX_GS1_128.' characters', $data);
        }

        $characters = [Code128Encoder::FNC1];

        foreach (str_split($data) as $character) {
            $characters[] = ElementString::SEPARATOR === $character ? Code128Encoder::FNC1 : \ord($character[0]);
        }

        $modules = Code128Encoder::modules(Code128Encoder::symbols($characters));

        return new self(Symbology::Gs1128, $data, $modules, str_repeat('0', \strlen($modules)), [new TextSpan($elements->humanReadable(), \strlen($modules) / 2)]);
    }

    /**
     * The guards of an EAN/UPC: the widths of the runs of modules, from the left, those that reach down into the
     * legend first and every other one after.
     */
    private static function guards(int ...$runs): string
    {
        $guards = '';
        $down = true;

        foreach ($runs as $length) {
            $guards .= str_repeat($down ? '1' : '0', $length);
            $down = !$down;
        }

        return $guards;
    }
}

<?php

declare(strict_types=1);

namespace Phil\Barcode\Gs1;

use Phil\Barcode\CheckDigit;
use Phil\Barcode\Exception\InvalidBarcode;

/**
 * A GS1 application identifier: the digits in brackets before a value, `(17)` for an expiry date, and the format of
 * that value — its length, fixed or up to a maximum, its characters, the GS1 check digit some carry, the decimals
 * the last digit of some says.
 */
final readonly class ApplicationIdentifier
{
    /**
     * The first two digits of the identifiers whose element has a length fixed by the standard, with that length,
     * identifier included: no FNC1 follows them, even before another element.
     */
    private const array PREDEFINED = [
        '00' => 20, '01' => 16, '02' => 16, '03' => 16, '04' => 18, '11' => 8, '12' => 8, '13' => 8, '14' => 8,
        '15' => 8, '16' => 8, '17' => 8, '18' => 8, '19' => 8, '20' => 4, '31' => 10, '32' => 10, '33' => 10,
        '34' => 10, '35' => 10, '36' => 10, '41' => 16,
    ];

    private const string CHARACTERS = '/^[!"%&\'()*+,\-.\/0-9:;<=>?A-Z_a-z]*$/D';

    /**
     * @param string   $code          the identifier's digits, two to four
     * @param string   $title         the data title GS1 gives it, `USE BY` or `BATCH/LOT`
     * @param int      $minLength     the fewest characters of the value
     * @param int      $maxLength     the most characters of the value; equal to the fewest for a fixed length
     * @param int      $numericPrefix the leading characters that must be digits, for a value made of a number and
     *                                a text: the currency of `(391n)`, the country of `(421)`
     * @param int|null $checkDigitOf  the leading digits that end with a GS1 check digit, null for none
     * @param int|null $decimals      the decimals of the value, said by the last digit of the identifier
     */
    public function __construct(
        public string $code,
        public string $title,
        public int $minLength,
        public int $maxLength,
        public ValueFormat $format = ValueFormat::Characters,
        public int $numericPrefix = 0,
        public ?int $checkDigitOf = null,
        public ?int $decimals = null,
    ) {
    }

    /**
     * Whether the element has a length the standard fixes for every identifier starting with the same two digits,
     * so that a reader finds its end without a separator.
     */
    public function isPredefinedLength(): bool
    {
        return isset(self::PREDEFINED[substr($this->code, 0, 2)]);
    }

    /**
     * @throws InvalidBarcode when the value is not of this identifier's format
     */
    public function check(string $value): void
    {
        $length = \strlen($value);
        $what = 'value of ('.$this->code.') '.$this->title;

        if ($length < $this->minLength || $length > $this->maxLength) {
            throw InvalidBarcode::of($what, $this->minLength === $this->maxLength ? $this->minLength.' characters' : $this->minLength.' to '.$this->maxLength.' characters', $value);
        }

        $digits = match ($this->format) {
            ValueFormat::Characters => $this->numericPrefix,
            default => $length,
        };

        // No leading digit asked is `\d{0}`, which any value matches.
        if (1 !== preg_match(self::CHARACTERS, $value) || 1 !== preg_match('/^\d{'.$digits.'}/', $value)) {
            throw InvalidBarcode::of($what, ValueFormat::Characters === $this->format ? 'GS1 characters'.(0 !== $this->numericPrefix ? ', the first '.$this->numericPrefix.' digits' : '') : 'digits', $value);
        }

        if (null !== $this->checkDigitOf && !CheckDigit::isValidGs1(substr($value, 0, $this->checkDigitOf))) {
            throw InvalidBarcode::checkDigit($what, $value, (string) CheckDigit::gs1(substr($value, 0, $this->checkDigitOf - 1)));
        }

        if (ValueFormat::Date === $this->format || ValueFormat::DateTime === $this->format) {
            $this->checkDate($value, $what);
        }
    }

    private function checkDate(string $value, string $what): void
    {
        $month = (int) substr($value, 2, 2);
        $day = (int) substr($value, 4, 2);
        // A 29 February is checked against 20YY: the 19YY that GS1's window may give instead has the same leap years.
        $valid = $month >= 1 && $month <= 12 && (0 === $day || checkdate($month, $day, (int) substr($value, 0, 2) + 2000));

        if (ValueFormat::DateTime === $this->format) {
            $valid = $valid && 0 !== $day && (int) substr($value, 6, 2) <= 23 && (int) substr($value, 8) <= 59;
        }

        if (!$valid) {
            throw InvalidBarcode::of($what, ValueFormat::Date === $this->format ? 'a date written YYMMDD' : 'a date and time written YYMMDDHHMM', $value);
        }
    }
}

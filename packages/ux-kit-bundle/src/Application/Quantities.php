<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Application;

use IntlListFormatter;
use InvalidArgumentException;
use Locale;
use MessageFormatter;

/**
 * Numbers written by ICU in a language, that of PHP when none is given: with their sign, shortened, as a size of file
 * or as a duration.
 */
final readonly class Quantities
{
    private const string MINUS = "\u{2212}";

    private const array SIZES = ['byte', 'kilobyte', 'megabyte', 'gigabyte', 'terabyte', 'petabyte'];

    private const array DURATIONS = ['day' => 86400, 'hour' => 3600, 'minute' => 60, 'second' => 1];

    /**
     * A number with its sign, always, the minus a true one: `+3`, `−5`, `+0`.
     */
    public function signed(int|float $number, ?string $locale = null): string
    {
        return $this->write('sign-always', $number, $locale);
    }

    public function plain(int|float $number, ?string $locale = null): string
    {
        return $this->write('', $number, $locale);
    }

    /**
     * A number shortened to its thousands or its millions: `1,2 k`, its unit in an `abbr` that says it whole.
     */
    public function compact(int|float $number, ?string $locale = null): string
    {
        return $this->withUnit(
            $this->write('compact-short', $number, $locale),
            $this->write('compact-long', $number, $locale),
        );
    }

    /**
     * A size in bytes, in the decimal unit that suits it: `3,4 Mo`, its unit in an `abbr` that says it whole.
     */
    public function bytes(int $bytes, ?string $locale = null): string
    {
        $size = $bytes;
        $unit = 0;

        // Rounded first: 999,960 bytes are 1 MB, never 1,000 kB.
        while (abs(round($size, 1)) >= 1000 && $unit < \count(self::SIZES) - 1) {
            $size /= 1000;
            ++$unit;
        }

        $skeleton = 'unit/'.self::SIZES[$unit].' .#';

        return $this->withUnit($this->write($skeleton, $size, $locale), $this->write($skeleton.' unit-width-full-name', $size, $locale));
    }

    /**
     * A duration in days, hours, minutes and seconds, those at zero left out: `1 h 30 min`.
     */
    public function duration(int $seconds, ?string $locale = null): string
    {
        if ($seconds < 0) {
            throw new InvalidArgumentException(\sprintf('A duration cannot be negative, %d given.', $seconds));
        }

        $parts = [];
        $left = $seconds;

        foreach (self::DURATIONS as $unit => $length) {
            $count = intdiv($left, $length);
            $left %= $length;

            if ($count > 0) {
                $parts[] = $this->write('unit/'.$unit, $count, $locale);
            }
        }

        if ([] === $parts) {
            return $this->write('unit/second', 0, $locale);
        }

        return (string) new IntlListFormatter($locale ?? Locale::getDefault(), IntlListFormatter::TYPE_UNITS, IntlListFormatter::WIDTH_NARROW)->format($parts);
    }

    private function write(string $skeleton, int|float $number, ?string $locale): string
    {
        $text = MessageFormatter::formatMessage($locale ?? Locale::getDefault(), '{0, number'.('' === $skeleton ? '' : ', ::'.$skeleton).'}', [$number]);

        return (string) preg_replace('/-(?=\p{N})/u', self::MINUS, (string) $text);
    }

    /**
     * The unit is what stands beside the digits, before or after them as the language wants; a number without one stays as it is.
     */
    private function withUnit(string $short, string $long): string
    {
        $unit = $this->unit($short);

        return str_replace($this->escape($unit), \sprintf('<abbr title="%s">%s</abbr>', $this->escape($this->unit($long)), $this->escape($unit)), $this->escape($short));
    }

    private function unit(string $text): string
    {
        return 1 === preg_match('/\p{L}(?:.*[\p{L}.])?/u', $text, $match) ? $match[0] : '';
    }

    private function escape(string $text): string
    {
        return htmlspecialchars($text, \ENT_QUOTES, 'UTF-8');
    }
}

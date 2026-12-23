<?php

declare(strict_types=1);

namespace Phil\UxKitBundle\Tests\Unit;

use InvalidArgumentException;
use Locale;
use Phil\UxKitBundle\Application\Quantities;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Quantities::class)]
final class QuantitiesTest extends TestCase
{
    private string $locale;

    protected function setUp(): void
    {
        $this->locale = Locale::getDefault();
        Locale::setDefault('fr');
    }

    protected function tearDown(): void
    {
        Locale::setDefault($this->locale);
    }

    /**
     * @return iterable<string, array{int|float, string}>
     */
    public static function signs(): iterable
    {
        yield 'above zero' => [3, '+3'];
        yield 'below, a true minus' => [-5, '−5'];
        yield 'zero' => [0, '+0'];
        yield 'with decimals' => [-1.5, '−1,5'];
    }

    #[DataProvider('signs')]
    public function testANumberWithItsSign(int|float $number, string $text): void
    {
        self::assertSame($text, new Quantities()->signed($number));
    }

    public function testAPlainNumber(): void
    {
        self::assertSame('−12,5', new Quantities()->plain(-12.5));
        self::assertSame('1,234', new Quantities()->plain(1234, 'en'));
    }

    /**
     * @return iterable<string, array{int|float, string, string}>
     */
    public static function compacts(): iterable
    {
        yield 'small, without a unit' => [12, 'fr', '12'];
        yield 'thousands in French' => [1234, 'fr', '1,2 <abbr title="millier">k</abbr>'];
        yield 'thousands in English, the unit against the digits' => [1234, 'en', '1.2<abbr title="thousand">K</abbr>'];
        yield 'below zero' => [-2500000, 'en', '−2.5<abbr title="million">M</abbr>'];
        yield 'an abbreviation with its point' => [1200000, 'de', '1,2 <abbr title="Millionen">Mio.</abbr>'];
    }

    #[DataProvider('compacts')]
    public function testACompactNumber(int|float $number, string $locale, string $html): void
    {
        self::assertSame($html, $this->spaces(new Quantities()->compact($number, $locale)));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function sizes(): iterable
    {
        yield 'none' => [0, '0 <abbr title="octet">o</abbr>'];
        yield 'the last before a kilobyte' => [999, '999 <abbr title="octets">o</abbr>'];
        yield 'a kilobyte' => [1000, '1 <abbr title="kilooctet">ko</abbr>'];
        yield 'rounded into the next unit' => [999960, '1 <abbr title="mégaoctet">Mo</abbr>'];
        yield 'not rounded into it' => [999940, '999,9 <abbr title="kilooctets">ko</abbr>'];
        yield 'megabytes' => [3440000, '3,4 <abbr title="mégaoctets">Mo</abbr>'];
        yield 'below zero' => [-3440000, '−3,4 <abbr title="mégaoctets">Mo</abbr>'];
        yield 'past the last unit' => [2_000_000_000_000_000_000, '2 000 <abbr title="pétaoctets">Po</abbr>'];
    }

    #[DataProvider('sizes')]
    public function testASizeInBytes(int $bytes, string $html): void
    {
        self::assertSame($html, $this->spaces(new Quantities()->bytes($bytes)));
    }

    /**
     * @return iterable<string, array{int, string}>
     */
    public static function durations(): iterable
    {
        yield 'none' => [0, '0 s'];
        yield 'seconds' => [59, '59 s'];
        yield 'a minute' => [60, '1 min'];
        yield 'an hour and a half' => [5400, '1 h 30 min'];
        yield 'hours and seconds' => [3601, '1 h 1 s'];
        yield 'days' => [2 * 86400 + 3 * 3600 + 4 * 60 + 5, '2 j 3 h 4 min 5 s'];
    }

    #[DataProvider('durations')]
    public function testADuration(int $seconds, string $text): void
    {
        self::assertSame($text, $this->spaces(new Quantities()->duration($seconds)));
    }

    public function testADurationInAnotherLanguage(): void
    {
        self::assertSame('1 hr 30 min', $this->spaces(new Quantities()->duration(5400, 'en')));
        self::assertSame('1 Std., 30 Min.', $this->spaces(new Quantities()->duration(5400, 'de')));
        self::assertSame('0 sec', $this->spaces(new Quantities()->duration(0, 'en')));
    }

    public function testADurationIsNeverNegative(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('-1 given');

        new Quantities()->duration(-1);
    }

    /** The no-break spaces ICU writes, as plain ones. */
    private function spaces(string $text): string
    {
        return str_replace(["\u{a0}", "\u{202f}"], ' ', $text);
    }
}

<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Unit\VariableMeasure;

use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\VariableMeasure\PriceCheckDigit;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(PriceCheckDigit::class)]
final class PriceCheckDigitTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function values(): iterable
    {
        // The examples of the GS1 General Specifications.
        yield 'four digits' => ['2875', 9];
        yield 'five digits' => ['14685', 6];
        yield 'zeros' => ['0000', 0];
        yield 'five zeros' => ['00000', 0];
        yield 'the first digit weighted 2-' => ['5000', 7];
        yield 'the second digit weighted 2-' => ['0700', 9];
        yield 'the third digit weighted 3' => ['0040', 6];
        yield 'the fourth digit weighted 5-' => ['0002', 7];
        yield 'five digits, the first weighted 5+' => ['30000', 3];
        yield 'five digits, the second weighted 2-' => ['01000', 4];
        yield 'five digits, the third weighted 5-' => ['00900', 2];
        yield 'five digits, the fourth weighted 5+' => ['00080', 8];
        yield 'five digits, the fifth weighted 2-' => ['00006', 2];
    }

    #[DataProvider('values')]
    public function testTheCheckDigit(string $value, int $check): void
    {
        self::assertSame($check, PriceCheckDigit::of($value));
    }

    public function testEveryDigitOfTheTablesCounts(): void
    {
        $four = [];
        $five = [];

        for ($d = 0; $d <= 9; ++$d) {
            foreach ([0, 1, 2, 3] as $position) {
                $four[$position][] = PriceCheckDigit::of(substr_replace('0000', (string) $d, $position, 1));
            }

            foreach ([0, 1, 2, 3, 4] as $position) {
                $five[$position][] = PriceCheckDigit::of(substr_replace('00000', (string) $d, $position, 1));
            }
        }

        self::assertSame([[0, 6, 2, 8, 4, 7, 3, 9, 5, 1], [0, 6, 2, 8, 4, 7, 3, 9, 5, 1], [0, 9, 8, 7, 6, 5, 4, 3, 2, 1], [0, 5, 7, 2, 4, 9, 1, 6, 8, 3]], $four);
        self::assertSame([[0, 1, 2, 3, 4, 5, 6, 7, 8, 9], [0, 4, 8, 3, 7, 9, 2, 6, 1, 5], [0, 1, 9, 8, 7, 6, 5, 4, 3, 2], [0, 1, 2, 3, 4, 5, 6, 7, 8, 9], [0, 4, 8, 3, 7, 9, 2, 6, 1, 5]], $five);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notValues(): iterable
    {
        yield 'three digits' => ['123'];
        yield 'six digits' => ['123456'];
        yield 'a letter' => ['12a4'];
        yield 'a line feed' => ["1234\n"];
        yield 'five digits and a line feed' => ["12345\n"];
    }

    #[DataProvider('notValues')]
    public function testOnlyFourOrFiveDigitsHaveACheckDigit(string $value): void
    {
        $this->expectException(InvalidBarcode::class);
        PriceCheckDigit::of($value);
    }
}

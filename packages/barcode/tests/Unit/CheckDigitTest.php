<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Unit;

use Phil\Barcode\CheckDigit;
use Phil\Barcode\Exception\InvalidBarcode;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CheckDigit::class)]
final class CheckDigitTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function gs1Keys(): iterable
    {
        yield 'EAN-13' => ['400638133393', 1];
        yield 'EAN-8' => ['9638507', 4];
        yield 'UPC-A' => ['03600029145', 2];
        yield 'GTIN-14' => ['1061414100001', 9];
        yield 'SSCC' => ['10614141123456789', 7];
        yield 'a check digit of zero' => ['978030640615', 7];
        yield 'one digit' => ['5', 5];
        yield 'zeros' => ['0000000', 0];
    }

    #[DataProvider('gs1Keys')]
    public function testTheGs1CheckDigit(string $digits, int $check): void
    {
        self::assertSame($check, CheckDigit::gs1($digits));
        self::assertTrue(CheckDigit::isValidGs1($digits.$check));
        self::assertFalse(CheckDigit::isValidGs1($digits.(($check + 1) % 10)));
    }

    public function testTheWeightsAlternateFromTheRight(): void
    {
        self::assertSame(7, CheckDigit::gs1('1'));
        self::assertSame(9, CheckDigit::gs1('10'));
        self::assertSame(3, CheckDigit::gs1('12'));
    }

    public function testAKeyOfThirtyTwoDigitsIsTheLongest(): void
    {
        self::assertSame(CheckDigit::gs1(str_repeat('1', 32)), CheckDigit::gs1(str_repeat('1', 32)));
        $this->expectException(InvalidBarcode::class);
        CheckDigit::gs1(str_repeat('1', 33));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notDigits(): iterable
    {
        yield 'empty' => [''];
        yield 'a letter' => ['12a4'];
        yield 'a line feed after' => ["1234\n"];
    }

    #[DataProvider('notDigits')]
    public function testOnlyDigitsHaveACheckDigit(string $text): void
    {
        $this->expectException(InvalidBarcode::class);
        CheckDigit::gs1($text);
    }

    public function testAValidKeyHasTwoDigitsAtLeastAndThirtyThreeAtMost(): void
    {
        self::assertFalse(CheckDigit::isValidGs1('0'));
        self::assertTrue(CheckDigit::isValidGs1('00'));
        self::assertTrue(CheckDigit::isValidGs1(str_repeat('0', 33)));
        self::assertFalse(CheckDigit::isValidGs1(str_repeat('0', 34)));
        self::assertFalse(CheckDigit::isValidGs1("00\n"));
        self::assertFalse(CheckDigit::isValidGs1('0a'));
    }

    public function testTheIsbn10CheckCharacter(): void
    {
        self::assertSame('2', CheckDigit::isbn10('030640615'));
        self::assertSame('X', CheckDigit::isbn10('080442957'));
        self::assertSame('0', CheckDigit::isbn10('000000000'));
        self::assertSame('9', CheckDigit::isbn10('000000001'));
        self::assertSame('1', CheckDigit::isbn10('100000000'));
    }

    public function testAnIsbn10CheckNeedsNineDigits(): void
    {
        $this->expectException(InvalidBarcode::class);
        CheckDigit::isbn10("03064061\n");
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notNine(): iterable
    {
        yield 'nine digits after a letter' => ['A030640615'];
        yield 'ten digits' => ['0306406152'];
        yield 'nine digits and a line feed' => ["030640615\n"];
    }

    #[DataProvider('notNine')]
    public function testAnIsbn10CheckNeedsTheWholeTextToBeNineDigits(string $text): void
    {
        $this->expectException(InvalidBarcode::class);
        $this->expectExceptionMessageIsOrContains('The first digits of an ISBN-10 must be nine digits; got ');
        CheckDigit::isbn10($text);
    }
}

<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Unit;

use Phil\Barcode\Exception\InvalidBarcode;
use Phil\Barcode\UpcE;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(UpcE::class)]
final class UpcETest extends TestCase
{
    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pairs(): iterable
    {
        yield 'sixth digit 0' => ['01234505', '012000003455'];
        yield 'sixth digit 1' => ['01234514', '012100003454'];
        yield 'sixth digit 2' => ['04252614', '042100005264'];
        yield 'sixth digit 3' => ['01234531', '012300000451'];
        yield 'sixth digit 4' => ['01234543', '012340000053'];
        yield 'sixth digit 5' => ['01234558', '012345000058'];
        yield 'sixth digit 9' => ['01234596', '012345000096'];
        yield 'number system 1' => ['11234562', '112345000062'];
    }

    #[DataProvider('pairs')]
    public function testAUpcEExpandsAndTheUpcACompressesBack(string $upcE, string $upcA): void
    {
        self::assertSame($upcA, UpcE::expand($upcE));
        self::assertSame($upcE, UpcE::compress($upcA));
        self::assertSame($upcE, UpcE::complete(substr($upcE, 0, 7)));
    }

    public function testEveryUpcEOfASampleComesBackToTheSameUpcA(): void
    {
        for ($n = 0; $n < 2000; $n += 7) {
            $upcE = UpcE::complete('0'.str_pad((string) ($n * 499 % 1_000_000), 6, '0', \STR_PAD_LEFT));
            $upcA = UpcE::expand($upcE);

            self::assertSame($upcA, UpcE::expand(UpcE::compress($upcA) ?? ''), $upcE);
        }
    }

    public function testAUpcEWrittenTheLongWayExpandsAndCompressesToTheShortOne(): void
    {
        // 0120453: its third digit could have taken the sixth place.
        $upcE = UpcE::complete('0120453');

        self::assertSame('012000000454', UpcE::expand($upcE));
        self::assertSame('01204504', UpcE::compress('012000000454'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function notCompressible(): iterable
    {
        yield 'number system 2' => ['212345000069'];
        yield 'zeros missing' => ['012345678905'];
        yield 'sixth digit 0 to 2 with a fourth digit' => ['012000013454'];
        yield 'a manufacturer ending 300 with a product of more than two digits' => ['012300001236'];
        yield 'a manufacturer ending 0 with a product of more than one digit' => ['012340000121'];
        yield 'a product ending below 5 behind a full manufacturer' => ['012345000041'];
        yield 'a manufacturer ending 00 with three product digits not after two zeros' => ['012000103452'];
    }

    #[DataProvider('notCompressible')]
    public function testAUpcAWhoseZerosFallElsewhereHasNoUpcE(string $upcA): void
    {
        self::assertNull(UpcE::compress($upcA));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badUpcE(): iterable
    {
        yield 'seven digits' => ['0123450'];
        yield 'number system 2' => ['21234505'];
        yield 'a wrong check digit' => ['01234506'];
        yield 'a line feed' => ["0123450\n"];
    }

    #[DataProvider('badUpcE')]
    public function testABadUpcEIsRefused(string $upcE): void
    {
        $this->expectException(InvalidBarcode::class);
        UpcE::expand($upcE);
    }

    public function testTheCheckDigitIsTheUpcAs(): void
    {
        try {
            UpcE::expand('01234506');
            self::fail('The check digit was accepted.');
        } catch (InvalidBarcode $invalidBarcode) {
            self::assertStringContainsString('5 was expected', $invalidBarcode->getMessage());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badUpcA(): iterable
    {
        yield 'eleven digits' => ['01200000345'];
        yield 'a wrong check digit' => ['012000003454'];
        yield 'a line feed' => ["01200000345\n"];
    }

    #[DataProvider('badUpcA')]
    public function testABadUpcAIsRefused(string $upcA): void
    {
        $this->expectException(InvalidBarcode::class);
        UpcE::compress($upcA);
    }

    public function testAWrongUpcACheckDigitSaysTheRightOne(): void
    {
        $this->expectExceptionMessageIsOrContains('5 was expected');
        UpcE::compress('012000003454');
    }

    public function testCompletingNeedsSevenDigitsOfNumberSystem0Or1(): void
    {
        $this->expectException(InvalidBarcode::class);
        UpcE::complete('2123450');
    }

    public function testCompletingRefusesALineFeed(): void
    {
        $this->expectException(InvalidBarcode::class);
        UpcE::complete("012345\n");
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function wholeTexts(): iterable
    {
        $seven = 'UPC-E without its check digit must be seven digits starting with 0 or 1';
        $eight = 'UPC-E must be eight digits starting with 0 or 1';
        $twelve = 'UPC-A must be twelve digits';

        yield 'seven digits after another' => ['complete', '20123456', $seven];
        yield 'eight digits to complete' => ['complete', '01234567', $seven];
        yield 'seven digits and a line feed to complete' => ['complete', "0123456\n", $seven];
        yield 'eight digits after another' => ['expand', '201234565', $eight];
        yield 'nine digits to expand' => ['expand', '012345650', $eight];
        yield 'eight digits and a line feed to expand' => ['expand', "01234565\n", $eight];
        yield 'twelve digits after a letter' => ['compress', 'A012000003455', $twelve];
        yield 'thirteen digits to compress' => ['compress', '0120000034550', $twelve];
        yield 'twelve digits and a line feed to compress' => ['compress', "012000003455\n", $twelve];
        yield 'a letter to compress' => ['compress', '01200000345A', $twelve];
    }

    #[DataProvider('wholeTexts')]
    public function testEachReaderTakesTheWholeText(string $reader, string $text, string $message): void
    {
        $this->expectException(InvalidBarcode::class);
        $this->expectExceptionMessageIsOrContains('The '.$message.'; got ');

        match ($reader) {
            'complete' => UpcE::complete($text),
            'expand' => UpcE::expand($text),
            default => UpcE::compress($text),
        };
    }
}

<?php

declare(strict_types=1);

namespace Phil\Barcode\Tests\Unit\Encoding;

use Phil\Barcode\Encoding\EanUpcEncoder;
use Phil\Barcode\Tests\Support\Decoder;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(EanUpcEncoder::class)]
final class EanUpcEncoderTest extends TestCase
{
    public function testAnEan13ReadsBackForEveryFirstDigit(): void
    {
        foreach (['0036000291452', '1234567890128', '2000000000015', '3000000000007', '4006381333931', '5901234123457', '6291041500213', '7501031311309', '8412345678905', '9780306406157'] as $digits) {
            $modules = EanUpcEncoder::ean13($digits);

            self::assertSame(95, \strlen($modules));
            self::assertSame($digits, Decoder::ean13($modules));
        }
    }

    public function testTheModulesOfAnEan13(): void
    {
        self::assertSame(
            '10100011010100111010111101111010001001011001101010100001010000101000010111010010000101100110101',
            EanUpcEncoder::ean13('4006381333931'),
        );
    }

    public function testAnEan8ReadsBack(): void
    {
        $modules = EanUpcEncoder::ean8('96385074');

        self::assertSame(67, \strlen($modules));
        self::assertSame('101', substr($modules, 0, 3));
        self::assertSame('101', substr($modules, -3));
        self::assertSame('96385074', Decoder::ean8($modules));
    }

    public function testAUpcEWritesItsSetsByItsNumberSystemAndCheckDigit(): void
    {
        $sets = [];

        foreach (['01234505', '01234514', '04252614', '01234531', '01234543', '01234558', '01234596', '11234562'] as $digits) {
            $modules = EanUpcEncoder::upcE($digits);
            self::assertSame(51, \strlen($modules));
            [$six, $set] = Decoder::upcE($modules);
            self::assertSame(substr($digits, 1, 6), $six);
            $sets[$digits] = $set;
        }

        self::assertSame([
            '01234505' => 'GLLGGL',
            '01234514' => 'GLGGLL',
            '04252614' => 'GLGGLL',
            '01234531' => 'GGLGLL',
            '01234543' => 'GGLLLG',
            '01234558' => 'GLGLLG',
            '01234596' => 'GLLLGG',
            '11234562' => 'LLGGLG',
        ], $sets);
    }

    public function testEveryCheckDigitHasItsOwnSets(): void
    {
        $sets = [];

        for ($check = 0; $check <= 9; ++$check) {
            $sets[] = Decoder::upcE(EanUpcEncoder::upcE('0000000'.$check))[1];
            self::assertSame(strtr(end($sets), 'LG', 'GL'), Decoder::upcE(EanUpcEncoder::upcE('1000000'.$check))[1]);
        }

        self::assertSame(['GGGLLL', 'GGLGLL', 'GGLLGL', 'GGLLLG', 'GLGGLL', 'GLLGGL', 'GLLLGG', 'GLGLGL', 'GLGLLG', 'GLLGLG'], $sets);
    }
}

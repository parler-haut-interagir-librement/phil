<?php

declare(strict_types=1);

namespace Phil\WebauthnFixtures\Tests\Unit;

use InvalidArgumentException;
use Phil\WebauthnFixtures\CborEncoder;
use Phil\WebauthnFixtures\CborWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Both writers against the examples of RFC 8949, Appendix A, and the edges of each header width.
 */
#[CoversClass(CborWriter::class)]
#[CoversClass(CborEncoder::class)]
final class CborTest extends TestCase
{
    /**
     * @return iterable<string, array{int, string}>
     */
    public static function integers(): iterable
    {
        foreach ([0 => '00', 1 => '01', 23 => '17', 24 => '1818', 100 => '1864', 255 => '18ff', 256 => '190100', 1000 => '1903e8', 65535 => '19ffff', 65536 => '1a00010000', 1000000 => '1a000f4240', 4294967295 => '1affffffff', 4294967296 => '1b0000000100000000', 1000000000000 => '1b000000e8d4a51000', -1 => '20', -10 => '29', -24 => '37', -25 => '3818', -100 => '3863', -1000 => '3903e7'] as $value => $hex) {
            yield (string) $value => [$value, $hex];
        }
    }

    #[DataProvider('integers')]
    public function testIntegers(int $value, string $hex): void
    {
        self::assertSame($hex, bin2hex(CborWriter::int($value)));
        self::assertSame($hex, bin2hex(CborEncoder::encode($value)));
    }

    public function testStrings(): void
    {
        self::assertSame('40', bin2hex(CborWriter::bytes('')));
        self::assertSame('4401020304', bin2hex(CborWriter::bytes("\x01\x02\x03\x04")));
        self::assertSame('60', bin2hex(CborWriter::text('')));
        self::assertSame('6449455446', bin2hex(CborWriter::text('IETF')));
        self::assertSame('5818'.str_repeat('61', 24), bin2hex(CborWriter::bytes(str_repeat('a', 24))));

        self::assertSame('4401020304', bin2hex(CborEncoder::encode(CborEncoder::bytes("\x01\x02\x03\x04"))));
        self::assertSame('6449455446', bin2hex(CborEncoder::encode('IETF')));
        self::assertSame('7818'.str_repeat('61', 24), bin2hex(CborEncoder::encode(str_repeat('a', 24))));
    }

    public function testArraysAndMaps(): void
    {
        self::assertSame('80', bin2hex(CborWriter::array([])));
        self::assertSame('83010203', bin2hex(CborWriter::array([CborWriter::int(1), CborWriter::int(2), CborWriter::int(3)])));
        self::assertSame('a0', bin2hex(CborWriter::map([])));
        self::assertSame('a201020304', bin2hex(CborWriter::map([1 => 2, 3 => 4])));
        self::assertSame('a2616101616282', bin2hex(CborWriter::map(['a' => 1, 'b' => "\x82"])));
        self::assertSame('a1206161', bin2hex(CborWriter::map([-1 => CborWriter::text('a')])));

        self::assertSame('80', bin2hex(CborEncoder::encode([])));
        self::assertSame('8301820203820405', bin2hex(CborEncoder::encode([1, [2, 3], [4, 5]])));
        self::assertSame('a201020304', bin2hex(CborEncoder::encode([1 => 2, 3 => 4])));
        self::assertSame('a26161016162820203', bin2hex(CborEncoder::encode(['a' => 1, 'b' => [2, 3]])));
    }

    public function testSimpleValues(): void
    {
        self::assertSame('f4', bin2hex(CborEncoder::encode(false)));
        self::assertSame('f5', bin2hex(CborEncoder::encode(true)));
        self::assertSame('f6', bin2hex(CborEncoder::encode(null)));
    }

    public function testAHeaderAlone(): void
    {
        self::assertSame('9b0000000100000000', bin2hex(CborWriter::head(4, 4294967296)));
        self::assertSame('b7', bin2hex(CborWriter::head(5, 23)));
        self::assertSame('b818', bin2hex(CborWriter::head(5, 24)));
    }

    public function testAValueWithoutCborFormIsRefused(): void
    {
        try {
            CborEncoder::encode(1.5);
            self::fail('A float has no form here.');
        } catch (InvalidArgumentException $invalidArgumentException) {
            self::assertSame('Not written.', $invalidArgumentException->getMessage());
        }
    }
}

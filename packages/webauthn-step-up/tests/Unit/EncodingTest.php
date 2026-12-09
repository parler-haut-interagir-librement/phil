<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Tests\Unit;

use Phil\WebauthnStepUp\Algorithm;
use Phil\WebauthnStepUp\Exception\MalformedInput;
use Phil\WebauthnStepUp\Internal\Base64Url;
use Phil\WebauthnStepUp\Internal\Cbor;
use Phil\WebauthnStepUp\Internal\Der;
use Phil\WebauthnStepUp\Tests\Support\Authenticator;
use Phil\WebauthnStepUp\Tests\Support\CborWriter;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Base64Url::class)]
#[CoversClass(Cbor::class)]
#[CoversClass(Der::class)]
#[CoversClass(MalformedInput::class)]
final class EncodingTest extends TestCase
{
    public function testBase64UrlIsWrittenWithoutPaddingAndReadBack(): void
    {
        self::assertSame('YQ', Base64Url::encode('a'));
        self::assertSame('YWI', Base64Url::encode('ab'));
        self::assertSame('YWJj', Base64Url::encode('abc'));
        self::assertSame('-_-_', Base64Url::encode("\xFB\xFF\xBF"));
        self::assertSame("\xFB\xFF\xBF", Base64Url::decode('-_-_'));
        self::assertSame('a', Base64Url::decode('YQ'));
        self::assertSame('', Base64Url::decode(''));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function badBase64Url(): iterable
    {
        yield 'padding' => ['YQ=='];
        yield 'the standard alphabet' => ['+/+/'];
        yield 'white space' => ['YW Jj'];
        yield 'a new line at the end' => ["YWJj\n"];
        yield 'one character left over' => ['YWJjZ'];
        yield 'unused bits set' => ['YR'];
    }

    #[DataProvider('badBase64Url')]
    public function testBase64UrlIsReadStrictly(string $text): void
    {
        $this->expectException(MalformedInput::class);

        Base64Url::decode($text);
    }

    public function testCborReadsTheItemsOfACoseKey(): void
    {
        $bytes = CborWriter::map([1 => 2, 3 => -7, -1 => 1, -2 => CborWriter::bytes('xx'), 'name' => CborWriter::text('été'), 9 => CborWriter::array([CborWriter::int(0), "\xF4", "\xF5", "\xF6", "\xF7"])]);

        self::assertSame([1 => 2, 3 => -7, -1 => 1, -2 => 'xx', 'name' => 'été', 9 => [0, false, true, null, null]], Cbor::decode($bytes));
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function integers(): iterable
    {
        foreach ([0, 23, 24, 255, 256, 65_535, 65_536, 0xFFFFFFFF, 0x100000000, \PHP_INT_MAX, -1, -24, -25, -256, -257, -65_537, -0x100000001, \PHP_INT_MIN] as $value) {
            yield (string) $value => [$value];
        }
    }

    #[DataProvider('integers')]
    public function testCborReadsIntegersOfEachSize(int $value): void
    {
        self::assertSame($value, Cbor::decode(CborWriter::int($value)));
    }

    public function testCborTellsWhereAnItemEnds(): void
    {
        self::assertSame([24, 3], Cbor::decodeAt("\xFF\x18\x18\xFF", 1));
        self::assertSame(['ab', 4], Cbor::decodeAt("\x00\x42ab", 1));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function badCbor(): iterable
    {
        yield 'nothing' => ['', 'cut short'];
        yield 'bytes after the item' => ["\x00\x00", 'followed by more bytes'];
        yield 'an integer cut short' => ["\x19\x01", 'cut short'];
        yield 'a 64-bit integer cut short' => ["\x1B\x00\x00\x00\x00\x00\x00\x00", 'cut short'];
        yield 'an integer too big for PHP' => ["\x1B\x80\x00\x00\x00\x00\x00\x00\x00", 'does not fit'];
        yield 'a negative integer too big for PHP' => ["\x3B\x80\x00\x00\x00\x00\x00\x00\x00", 'does not fit'];
        yield 'an indefinite length' => ["\x5F\x41a\xFF", 'definite'];
        yield 'a reserved length' => ["\x1C", 'definite'];
        yield 'a string cut short' => ["\x43ab", 'string is cut short'];
        yield 'text that is not UTF-8' => ["\x62\xC3\x28", 'not UTF-8'];
        yield 'an array cut short' => ["\x83\x00\x00", 'cut short'];
        yield 'an array longer than the bytes' => ["\x9A\x00\x00\x10\x00\x00", 'array is cut short'];
        yield 'a map longer than the bytes' => ["\xA2\x01\x02\x03", 'map is cut short'];
        yield 'a map key that is a list' => ["\xA1\x80\x00", 'integer or a string'];
        yield 'a map key that is null' => ["\xA1\xF6\x00", 'integer or a string'];
        yield 'a key twice' => ["\xA2\x01\x00\x01\x00", 'each key once'];
        yield 'a tag' => ["\xC0\x00", 'tags'];
        yield 'a float' => ["\xF9\x3C\x00", 'simple values'];
        yield 'another simple value' => ["\xF0", 'simple values'];
        yield 'too deep' => [str_repeat("\x81", 9)."\x00", 'too deep'];
    }

    #[DataProvider('badCbor')]
    public function testCborRefusesWhatItDoesNotRead(string $bytes, string $why): void
    {
        $this->expectException(MalformedInput::class);
        $this->expectExceptionMessageIsOrContains($why);

        Cbor::decode($bytes);
    }

    public function testCborReadsEightLevelsOfNesting(): void
    {
        self::assertSame([[[[[[[[0]]]]]]]], Cbor::decode(str_repeat("\x81", 8)."\x00"));
    }

    public function testCborChecksAnArrayAgainstTheBytesLeftAfterItsOffset(): void
    {
        $this->expectException(MalformedInput::class);
        $this->expectExceptionMessageIsOrContains('array is cut short');

        Cbor::decodeAt("\x00\x00\x00\x00\x83\x00", 4);
    }

    public function testCborCountsTheNestingOfMapKeysAndValues(): void
    {
        self::assertSame([[[[[[[[0 => 0]]]]]]]], Cbor::decode(str_repeat("\x81", 7)."\xA1\x00\x00"));
        self::assertSame([0 => [[[[[[[0]]]]]]]], Cbor::decode("\xA1\x00".str_repeat("\x81", 7)."\x00"));

        foreach (["\xA1\x00".str_repeat("\x81", 8)."\x00", "\xA1".str_repeat("\x81", 8)."\x00\x00"] as $bytes) {
            try {
                Cbor::decode($bytes);
                self::fail('Nine levels were read.');
            } catch (MalformedInput $malformed) {
                self::assertStringContainsString('too deep', $malformed->getMessage());
            }
        }
    }

    public function testDerWritesTheShortestLength(): void
    {
        self::assertSame("\x04\x00", Der::encode(0x04, ''));
        self::assertSame("\x04\x7F".str_repeat('a', 127), Der::encode(0x04, str_repeat('a', 127)));
        self::assertSame("\x04\x81\x80".str_repeat('a', 128), Der::encode(0x04, str_repeat('a', 128)));
        self::assertSame("\x30\x81\xFF", substr(Der::encode(0x30, str_repeat('a', 255)), 0, 3));
        self::assertSame("\x30\x82\x01\x00", substr(Der::encode(0x30, str_repeat('a', 256)), 0, 4));
        self::assertSame("\x30\x83\x01\x00\x00", substr(Der::encode(0x30, str_repeat('a', 65_536)), 0, 5));
    }

    public function testDerWritesAnUnsignedInteger(): void
    {
        self::assertSame("\x02\x01\x7F", Der::unsigned("\x7F"));
        self::assertSame("\x02\x02\x00\x80", Der::unsigned("\x80"));
        self::assertSame("\x02\x03\x01\x00\x01", Der::unsigned("\x01\x00\x01"));
    }

    public function testDerWritesThePemOpenSslWrites(): void
    {
        foreach ([Algorithm::ES256, Algorithm::RS256] as $algorithm) {
            $der = new Authenticator($algorithm)->spki();
            $key = openssl_pkey_get_public(Der::pem($der));
            self::assertNotFalse($key);
            $details = openssl_pkey_get_details($key);
            self::assertIsArray($details);

            self::assertSame($details['key'], Der::pem($der));
        }
    }
}

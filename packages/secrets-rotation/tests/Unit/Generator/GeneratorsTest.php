<?php

declare(strict_types=1);

namespace Phil\SecretsRotation\Tests\Unit\Generator;

use Phil\SecretsRotation\Exception\InvalidConfiguration;
use Phil\SecretsRotation\Generator\RandomBytes;
use Phil\SecretsRotation\Generator\RandomText;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(RandomBytes::class)]
#[CoversClass(RandomText::class)]
final class GeneratorsTest extends TestCase
{
    public function testRandomBytesGives32BytesByDefault(): void
    {
        $generator = new RandomBytes();

        self::assertSame(32, $generator->length);
        self::assertSame(32, \strlen($generator->generate()));
        self::assertNotSame($generator->generate(), $generator->generate());
    }

    #[DataProvider('byteLengths')]
    public function testRandomBytesGives16To1024Bytes(int $length, bool $accepted): void
    {
        if (!$accepted) {
            $this->expectException(InvalidConfiguration::class);
            $this->expectExceptionMessageIs(\sprintf('A generated key holds 16 to 1024 bytes; got %d.', $length));
        }

        self::assertSame($length, \strlen(new RandomBytes($length)->generate()));
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function byteLengths(): iterable
    {
        yield '15' => [15, false];
        yield '16' => [16, true];
        yield '1024' => [1024, true];
        yield '1025' => [1025, false];
    }

    public function testRandomTextGives43Base64UrlCharactersByDefault(): void
    {
        $generator = new RandomText();

        self::assertSame(43, $generator->length);
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{43}$/', $generator->generate());
        self::assertNotSame($generator->generate(), $generator->generate());
    }

    #[DataProvider('textLengths')]
    public function testRandomTextGives22To1024Characters(int $length, bool $accepted): void
    {
        if (!$accepted) {
            $this->expectException(InvalidConfiguration::class);
            $this->expectExceptionMessageIs(\sprintf('A generated text key holds 22 to 1024 characters, 128 bits at least; got %d.', $length));
        }

        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{'.$length.'}$/', new RandomText($length)->generate());
    }

    /**
     * @return iterable<string, array{int, bool}>
     */
    public static function textLengths(): iterable
    {
        yield '21' => [21, false];
        yield '22' => [22, true];
        yield '1024' => [1024, true];
        yield '1025' => [1025, false];
    }
}

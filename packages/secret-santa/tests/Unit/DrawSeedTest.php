<?php

declare(strict_types=1);

namespace Phil\SecretSanta\Tests\Unit;

use Phil\SecretSanta\DrawSeed;
use Phil\SecretSanta\Exception\InvalidInput;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(DrawSeed::class)]
final class DrawSeedTest extends TestCase
{
    private const string ZERO = '0000000000000000000000000000000000000000000000000000000000000000';

    public function testTheCommitmentIsAPrefixedSha256(): void
    {
        $seed = DrawSeed::fromHex(self::ZERO);

        self::assertSame(self::ZERO, $seed->hex());
        self::assertSame('c597e3ca5c8d8b5a2d5a7ce342aa1ff4bbc1474634f9b9786abb3ad6bbbbbeb4', $seed->commitment());
    }

    public function testMatchesItsCommitmentOnly(): void
    {
        $seed = DrawSeed::fromHex(self::ZERO);

        self::assertTrue($seed->matches('c597e3ca5c8d8b5a2d5a7ce342aa1ff4bbc1474634f9b9786abb3ad6bbbbbeb4'));
        self::assertTrue($seed->matches('C597E3CA5C8D8B5A2D5A7CE342AA1FF4BBC1474634F9B9786ABB3AD6BBBBBEB4'));
        self::assertFalse($seed->matches('c597e3ca5c8d8b5a2d5a7ce342aa1ff4bbc1474634f9b9786abb3ad6bbbbbeb5'));
        self::assertFalse(DrawSeed::generate()->matches($seed->commitment()));
    }

    public function testGeneratesThirtyTwoSecureBytes(): void
    {
        $seed = DrawSeed::generate();

        self::assertMatchesRegularExpression('/\A[0-9a-f]{64}\z/', $seed->hex());
        self::assertNotSame($seed->hex(), DrawSeed::generate()->hex());
        self::assertTrue(DrawSeed::fromHex($seed->hex())->matches($seed->commitment()));
    }

    public function testEachEngineStartsAtTheBeginningOfTheSequence(): void
    {
        $seed = DrawSeed::fromHex('4b25923a4f31b83195ceb0d160e0a1a6d1556b5a2cd4c582ff40aa0498ae1578');
        $first = $seed->engine();
        $value = $first->generate();

        self::assertNotSame($value, $first->generate());
        self::assertSame($value, $seed->engine()->generate());
        self::assertNotSame($value, DrawSeed::fromHex('b6dc9083da372fed2119ace11ae9ba8713f7e30827e854371eb5d2335aec664b')->engine()->generate());
    }

    public function testADumpShowsTheCommitmentOnly(): void
    {
        $seed = DrawSeed::fromHex(self::ZERO);

        self::assertSame(['commitment' => $seed->commitment()], $seed->__debugInfo());
        self::assertStringNotContainsString(self::ZERO, print_r($seed, true));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidSeeds(): iterable
    {
        yield 'too short' => [substr(self::ZERO, 1)];
        yield 'too long' => [self::ZERO.'0'];
        yield 'uppercase' => [str_repeat('A', 64)];
        yield 'not hexadecimal' => [str_repeat('g', 64)];
        yield 'a trailing line feed' => [self::ZERO."\n"];
        yield 'empty' => [''];
    }

    #[DataProvider('invalidSeeds')]
    public function testRefuses(string $hex): void
    {
        $this->expectException(InvalidInput::class);
        $this->expectExceptionMessageIsOrContains('A draw seed is 64 lowercase hexadecimal digits.');

        DrawSeed::fromHex($hex);
    }
}

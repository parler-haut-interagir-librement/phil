<?php

declare(strict_types=1);

namespace Phil\DelegatedAccountsBundle\Tests\Unit\Doctrine;

use DateTimeImmutable;
use InvalidArgumentException;
use Phil\DelegatedAccountsBundle\Infrastructure\Doctrine\Microseconds;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use UnexpectedValueException;

#[CoversClass(Microseconds::class)]
final class MicrosecondsTest extends TestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function instants(): iterable
    {
        yield 'the epoch' => ['1970-01-01T00:00:00.000000+00:00', 0];
        yield 'a fraction after the epoch' => ['1970-01-01T00:00:01.250000+00:00', 1_250_000];
        yield 'a fraction before the epoch' => ['1969-12-31T23:59:59.250000+00:00', -750_000];
        yield 'a whole second before the epoch' => ['1969-12-31T23:59:59.000000+00:00', -1_000_000];
        yield 'another time zone' => ['2026-12-22T09:30:00.000042-05:00', 1_797_949_800_000_042];
    }

    #[DataProvider('instants')]
    public function testAnInstantIsKeptToTheMicrosecondAndReadBackInUtc(string $instant, int $microseconds): void
    {
        $at = new DateTimeImmutable($instant);

        self::assertSame($microseconds, Microseconds::of($at));

        $read = Microseconds::toInstant($microseconds);

        self::assertSame($at->format('U.u'), $read->format('U.u'));
        self::assertSame('UTC', $read->getTimezone()->getName());
    }

    public function testTheDecimalStringOfADriverIsReadAsTheInteger(): void
    {
        self::assertSame('1797949800.000042', Microseconds::toInstant('1797949800000042')->format('U.u'));
        self::assertSame('1969-12-31 23:59:59.250000', Microseconds::toInstant('-750000')->format('Y-m-d H:i:s.u'));
        self::assertSame(-9_223_372_036_854_775_807, Microseconds::integer('-9223372036854775807'));
    }

    public function testANullInstantStaysNull(): void
    {
        self::assertNull(Microseconds::toNullableInstant(null));
        self::assertSame('5.000000', Microseconds::toNullableInstant(5_000_000)?->format('U.u'));
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function notIntegers(): iterable
    {
        yield 'a float' => [1.5];
        yield 'a decimal' => ['1.5'];
        yield 'a number with a suffix' => ["12\n"];
        yield 'a number with a prefix' => [' 12'];
        yield 'too many digits' => ['12345678901234567890'];
        yield 'a sign alone' => ['-'];
        yield 'null' => [null];
    }

    #[DataProvider('notIntegers')]
    public function testAnythingButAnIntegerIsRefused(mixed $value): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIsOrContains('A stored instant or flag must be an integer, ');

        Microseconds::toInstant($value);
    }

    public function testTheLastSecondsABigintHoldsAreKept(): void
    {
        $latest = new DateTimeImmutable('@9223372036853')->setMicrosecond(999_999);
        $earliest = new DateTimeImmutable('@-9223372036853');

        self::assertSame(9_223_372_036_853_999_999, Microseconds::of($latest));
        self::assertSame(-9_223_372_036_853_000_000, Microseconds::of($earliest));
    }

    public function testAnInstantAfterWhatABigintHoldsIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('is beyond what the store keeps.');

        Microseconds::of(new DateTimeImmutable('@9223372036854'));
    }

    public function testAnInstantBeforeWhatABigintHoldsIsRefused(): void
    {
        $this->expectException(InvalidArgumentException::class);

        Microseconds::of(new DateTimeImmutable('@-9223372036854'));
    }
}

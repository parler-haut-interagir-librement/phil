<?php

declare(strict_types=1);

namespace Phil\ContentBundle\Tests\Unit\Infrastructure\Http;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ContentBundle\Infrastructure\Http\LocalMoment;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LocalMoment::class)]
final class LocalMomentTest extends TestCase
{
    #[DataProvider('moments')]
    public function testAMomentIsReadInItsTimeZone(string $text, string $zone, string $utc): void
    {
        $moment = LocalMoment::read($text, new DateTimeZone($zone));

        self::assertInstanceOf(DateTimeImmutable::class, $moment);
        self::assertSame($utc, $moment->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s'));
        self::assertSame($zone, $moment->getTimezone()->getName());
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function moments(): iterable
    {
        yield 'an ordinary day' => ['2026-12-01T08:00', 'America/Toronto', '2026-12-01 13:00:00'];
        yield 'spaces around' => [' 2026-12-01T08:00 ', 'UTC', '2026-12-01 08:00:00'];
        yield 'the hour that repeats in Toronto' => ['2026-11-01T01:30', 'America/Toronto', '2026-11-01 05:30:00'];
        yield 'the hour that repeats in Paris' => ['2026-10-25T02:30', 'Europe/Paris', '2026-10-25 00:30:00'];
        yield 'the start of the hour that repeats in Paris' => ['2026-10-25T02:00', 'Europe/Paris', '2026-10-25 00:00:00'];
        yield 'the hour after the one that repeats in Paris' => ['2026-10-25T03:00', 'Europe/Paris', '2026-10-25 02:00:00'];
        yield 'the hour that repeats in London' => ['2026-10-25T01:30', 'Europe/London', '2026-10-25 00:30:00'];
        yield 'the half hour that repeats in Lord Howe' => ['2026-04-05T01:45', 'Australia/Lord_Howe', '2026-04-04 14:45:00'];
        yield 'the day after the clocks go forward' => ['2026-03-30T01:30', 'Europe/Paris', '2026-03-29 23:30:00'];
        yield 'the day the clocks go forward' => ['2026-03-29T03:30', 'Europe/Paris', '2026-03-29 01:30:00'];
    }

    #[DataProvider('refused')]
    public function testWhatIsNotAMomentIsNotRead(string $text): void
    {
        self::assertNull(LocalMoment::read($text, new DateTimeZone('Europe/Paris')));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'nothing' => [''];
        yield 'another form' => ['2026-12-01 08:00'];
        yield 'a day that does not exist' => ['2026-02-30T08:00'];
        yield 'the hour the clocks skip' => ['2026-03-29T02:30'];
        yield 'a null byte' => ["2026-12-01\0T08:00"];
    }
}

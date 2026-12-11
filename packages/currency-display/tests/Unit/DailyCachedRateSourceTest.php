<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Tests\Unit;

use DateTimeImmutable;
use Phil\CurrencyDisplay\DailyCachedRateSource;
use Phil\CurrencyDisplay\Exception\RateUnavailable;
use Phil\CurrencyDisplay\Tests\Fixture\CountingRateSource;
use Phil\CurrencyDisplay\Tests\Fixture\RecordingCache;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Clock\MockClock;

#[CoversClass(DailyCachedRateSource::class)]
final class DailyCachedRateSourceTest extends TestCase
{
    public function testASourceIsAskedOncePerDay(): void
    {
        $source = new CountingRateSource();
        $cached = new DailyCachedRateSource($source, new ArrayAdapter(), new MockClock('2026-12-09 10:00'), 'bank_of_canada');

        $first = $cached->quotes(new DateTimeImmutable('2026-12-08 09:00'));
        $second = $cached->quotes(new DateTimeImmutable('2026-12-08 21:00'));
        $cached->quotes(new DateTimeImmutable('2026-12-07'));

        self::assertSame('2026-12-04', $first->observedOn->format('Y-m-d'));
        self::assertSame($first->observedOn->format('Y-m-d'), $second->observedOn->format('Y-m-d'));
        self::assertSame(['2026-12-08', '2026-12-07'], $source->asked);
    }

    public function testTwoNamesKeepTheirOwnAnswers(): void
    {
        $pool = new ArrayAdapter();
        $clock = new MockClock('2026-12-09 10:00');
        $first = new CountingRateSource();
        $second = new CountingRateSource();

        new DailyCachedRateSource($first, $pool, $clock, 'first')->quotes(new DateTimeImmutable('2026-12-08'));
        new DailyCachedRateSource($second, $pool, $clock, 'second')->quotes(new DateTimeImmutable('2026-12-08'));

        self::assertSame([['2026-12-08'], ['2026-12-08']], [$first->asked, $second->asked]);
        self::assertTrue($pool->hasItem('phil_currency_display.first.2026-12-08'));
    }

    public function testTodayIsKeptAnHourAndAPastDayAWeek(): void
    {
        $cache = new RecordingCache();
        $cached = new DailyCachedRateSource(new CountingRateSource(), $cache, new MockClock('2026-12-09 23:30', 'America/Toronto'), 'x');

        $cached->quotes(new DateTimeImmutable('2026-12-09'));
        $cached->quotes(new DateTimeImmutable('2026-12-08'));
        $cached->quotes(new DateTimeImmutable('2026-12-10'));

        self::assertSame([3600, 604_800, 3600], $cache->lifetimes);
    }

    public function testAFailureIsNotKept(): void
    {
        $failing = new CountingRateSource(fails: true);
        $cached = new DailyCachedRateSource($failing, new ArrayAdapter(), new MockClock('2026-12-09'), 'x');

        foreach ([1, 2] as $attempt) {
            try {
                $cached->quotes(new DateTimeImmutable('2026-12-09'));
            } catch (RateUnavailable) {
                self::assertCount($attempt, $failing->asked);
            }
        }

        self::assertSame(['2026-12-09', '2026-12-09'], $failing->asked);
    }
}

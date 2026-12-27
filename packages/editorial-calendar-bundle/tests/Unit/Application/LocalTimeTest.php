<?php

declare(strict_types=1);

namespace Phil\EditorialCalendarBundle\Tests\Unit\Application;

use DateTimeInterface;
use Phil\EditorialCalendarBundle\Application\LocalTime;
use Phil\EditorialCalendarBundle\Domain\Enum\Refusal;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\AssertsRefusal;
use Phil\EditorialCalendarBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(LocalTime::class)]
final class LocalTimeTest extends TestCase
{
    use AssertsRefusal;

    #[DataProvider('moments')]
    public function testAMomentIsRead(string $zone, string $value, ?string $moment): void
    {
        self::assertSame($moment, new LocalTime($zone)->read($value)?->format(DateTimeInterface::ATOM));
    }

    /**
     * @return iterable<string, array{string, string, string|null}>
     */
    public static function moments(): iterable
    {
        yield 'blank' => ['UTC', '', null];
        yield 'spaces' => ['UTC', '   ', null];
        yield 'with spaces around' => ['America/Toronto', ' 2026-05-07T09:30 ', '2026-05-07T09:30:00-04:00'];
        yield 'the first year' => ['UTC', '2000-01-01T00:00', '2000-01-01T00:00:00+00:00'];
        yield 'the last year' => ['UTC', '2199-12-31T23:59', '2199-12-31T23:59:00+00:00'];
        yield 'the first 1:30 when the clocks go back' => ['America/Toronto', '2026-11-01T01:30', '2026-11-01T01:30:00-04:00'];
        yield 'the hour skipped elsewhere' => ['America/Phoenix', '2026-03-08T02:30', '2026-03-08T02:30:00-07:00'];
    }

    #[DataProvider('refused')]
    public function testWhatIsNotAMoment(string $value): void
    {
        self::assertRefused(Refusal::Moment, static fn (): mixed => new LocalTime('America/Toronto')->read($value));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refused(): iterable
    {
        yield 'the hour the clocks skip' => ['2026-03-08T02:30'];
        yield 'no such day' => ['2026-02-30T10:00'];
        yield 'no such hour' => ['2026-02-03T25:00'];
        yield 'year 0' => ['0000-01-01T10:00'];
        yield 'before 2000' => ['1999-12-31T23:59'];
        yield 'after 2199' => ['2200-01-01T00:00'];
        yield 'year 9999' => ['9999-01-01T10:00'];
        yield 'seconds' => ['2026-05-07T09:30:15'];
        yield 'a day alone' => ['2026-05-07'];
        yield 'words' => ['tomorrow'];
        yield 'what follows a moment' => ['2026-05-07T09:30'.str_repeat(' ', 4).'x'];
        yield 'a byte null' => ["2026-05-07T09:30\0+1 day"];
    }

    public function testAFieldLeftAsItWasKeepsItsMoment(): void
    {
        $time = new LocalTime('America/Toronto');
        $second = World::at('2026-11-01 06:30:42');
        self::assertSame('2026-11-01T01:30', $time->field($second));
        self::assertSame($second, $time->read(' 2026-11-01T01:30', $second));
        self::assertSame('2026-11-01T01:31:00-04:00', $time->read('2026-11-01T01:31', $second)?->format(DateTimeInterface::ATOM));
        self::assertNull($time->read('', $second));
        self::assertSame('', $time->field(null));
    }

    public function testADay(): void
    {
        $time = new LocalTime('America/Toronto');
        self::assertSame('2026-05-07T00:00:00-04:00', $time->day('2026-05-07')?->format(DateTimeInterface::ATOM));

        foreach (['2026-02-30', '2026-5-7', '2026-05-07 ', '', '1999-12-31', '2200-01-01', "2026-05-0\0", '2026-05-071'] as $wrong) {
            self::assertNull($time->day($wrong), $wrong);
        }

        self::assertNotNull($time->day('2000-01-01'));
        self::assertNotNull($time->day('2199-12-31'));
    }

    /**
     * In Santiago the clocks go from 23:59 to 1:00 on the night of 5 to 6 September 2026: that day has no midnight.
     */
    public function testADayWithoutMidnight(): void
    {
        self::assertSame('2026-09-06T01:00:00-03:00', new LocalTime('America/Santiago')->day('2026-09-06')?->format(DateTimeInterface::ATOM));
    }

    public function testAMomentOnAnotherDay(): void
    {
        $time = new LocalTime('America/Toronto');
        $moment = World::at('2026-05-07 13:30:15');
        self::assertSame('2026-12-01T09:30:00-05:00', $time->onDay($moment, '2026-12-01')->format(DateTimeInterface::ATOM));
        self::assertSame('2026-05-07T09:30:15-04:00', $time->onDay($moment, '2026-05-07')->format(DateTimeInterface::ATOM), 'the day it has already');
        self::assertSame('2026-05-07T12:00:00-04:00', $time->onDay(null, '2026-05-07')->format(DateTimeInterface::ATOM));
        self::assertRefused(Refusal::Moment, static fn (): mixed => $time->onDay($moment, 'tomorrow'));
        self::assertRefused(Refusal::Moment, static fn (): mixed => $time->onDay(World::at('2026-05-07 06:30'), '2026-03-08'));
    }

    public function testTheTimeZoneIsThatOfPhpWhenNoneIsGiven(): void
    {
        self::assertSame([date_default_timezone_get(), 'Asia/Tokyo'], [new LocalTime()->zone->getName(), new LocalTime('Asia/Tokyo')->zone->getName()]);
    }
}

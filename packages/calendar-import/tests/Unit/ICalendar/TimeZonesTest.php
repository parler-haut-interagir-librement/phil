<?php

declare(strict_types=1);

namespace Phil\CalendarImport\Tests\Unit\ICalendar;

use Phil\CalendarImport\ICalendar\TimeZones;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(TimeZones::class)]
final class TimeZonesTest extends TestCase
{
    /**
     * @return iterable<string, array{string, ?string}>
     */
    public static function names(): iterable
    {
        yield 'one segment after a prefix' => ['/mozilla.org/UTC', 'UTC'];
        yield 'two segments' => ['/mozilla.org/20050126_1/America/Toronto', 'America/Toronto'];
        yield 'three segments, the longest names' => ['/x/y/America/Argentina/Buenos_Aires', 'America/Argentina/Buenos_Aires'];
        yield 'three segments after one' => ['x/america/argentina/buenos_aires', 'America/Argentina/Buenos_Aires'];
        yield 'one segment' => ['Nowhere', null];
        yield 'segments that name nothing' => ['/a/b/c/d/e', null];
    }

    #[DataProvider('names')]
    public function testANameThatEndsWithAnIanaNameIsThatZone(string $tzid, ?string $expected): void
    {
        $zones = new TimeZones();

        self::assertSame($expected, $zones->resolve($tzid)?->getName());
        self::assertSame($expected, $zones->resolve($tzid)?->getName());
    }

    public function testAnUnknownNameIsLookedUpOnce(): void
    {
        $zones = new TimeZones();
        $known = $this->time(static fn (): mixed => $zones->resolve('America/Toronto'));
        $unknown = $this->time(static fn (): mixed => $zones->resolve(str_repeat('a/', 127).'a'));

        self::assertLessThan(10.0, $unknown / $known);
    }

    public function testTheTimeOfAnUnknownNameDoesNotGrowWithItsSegments(): void
    {
        $zones = new TimeZones();
        $count = 0;
        // Each name is a new one, so that none is answered from the names already looked up.
        $short = $this->time(static function () use ($zones, &$count): void {
            $zones->resolve('a/b/c/'.++$count);
        }, 1_000);
        $long = $this->time(static function () use ($zones, &$count): void {
            $zones->resolve(str_repeat('a/', 120).++$count);
        }, 1_000);

        self::assertLessThan(8.0, $long / $short);
    }

    /**
     * The fastest of a few runs, in nanoseconds: a ratio of two of them is compared, never a duration.
     *
     * @param callable(int): mixed $work
     */
    private function time(callable $work, int $times = 5_000): float
    {
        $fastest = \PHP_INT_MAX;

        for ($run = 0; $run < 5; ++$run) {
            $start = hrtime(true);

            for ($index = 0; $index < $times; ++$index) {
                $work($index);
            }

            $fastest = min($fastest, hrtime(true) - $start);
        }

        return (float) $fastest;
    }
}

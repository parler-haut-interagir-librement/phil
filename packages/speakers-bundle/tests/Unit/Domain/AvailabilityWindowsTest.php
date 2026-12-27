<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Tests\Unit\Domain;

use DateTimeZone;
use Phil\Reservation\Interval;
use Phil\SpeakersBundle\Domain\ValueObject\AvailabilityWindows;
use Phil\SpeakersBundle\Tests\Unit\Fixture\World;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Random\Engine\Mt19937;
use Random\Randomizer;

#[CoversClass(AvailabilityWindows::class)]
final class AvailabilityWindowsTest extends TestCase
{
    public function testSpansThatOverlapOrTouchAreJoined(): void
    {
        $windows = World::windows(
            '2027-04-10 15:00',
            '2027-04-10 16:00',
            '2027-04-10 09:00',
            '2027-04-10 12:00',
            '2027-04-10 10:00',
            '2027-04-10 11:00',
            '2027-04-10 12:00',
            '2027-04-10 13:00',
            '2027-04-10 13:01',
            '2027-04-10 14:00',
        );

        self::assertSame(['10 09:00-13:00', '10 13:01-14:00', '10 15:00-16:00'], World::shown($windows));
        self::assertFalse($windows->isEmpty());
        self::assertTrue(new AvailabilityWindows([])->isEmpty());
    }

    public function testASpanBusyBeyondBothEndsLeavesNothing(): void
    {
        self::assertSame([], World::windows('2027-04-10 09:00', '2027-04-10 12:00')->without(World::windows('2027-04-10 08:00', '2027-04-10 13:00'))->intervals);
    }

    public function testWhatIsLeft(): void
    {
        $left = World::windows('2027-04-10 09:00', '2027-04-10 12:00', '2027-04-10 14:00', '2027-04-10 16:00')
            ->without(World::windows('2027-04-10 08:00', '2027-04-10 09:00', '2027-04-10 10:00', '2027-04-10 10:30', '2027-04-10 11:00', '2027-04-10 15:00', '2027-04-10 16:00', '2027-04-10 17:00'));

        self::assertSame(['10 09:00-10:00', '10 10:30-11:00', '10 15:00-16:00'], World::shown($left));
    }

    public function testLongEnoughToTheMinute(): void
    {
        $windows = World::windows('2027-04-10 09:00', '2027-04-10 09:50', '2027-04-10 10:00', '2027-04-10 10:49:59');

        self::assertSame(['10 09:00-09:50'], World::shown($windows->atLeast(50)));
        self::assertArrayHasKey(0, World::windows('2027-04-10 08:00', '2027-04-10 08:01', '2027-04-10 10:00', '2027-04-10 11:00')->atLeast(50)->intervals);
    }

    public function testASpanIsCoveredByOneAloneNotByTwo(): void
    {
        $windows = World::windows('2027-04-10 09:00', '2027-04-10 10:00', '2027-04-10 10:01', '2027-04-10 11:00');

        self::assertTrue($windows->cover(World::span('2027-04-10 09:00', '2027-04-10 10:00')));
        self::assertFalse($windows->cover(World::span('2027-04-10 09:30', '2027-04-10 10:30')));
    }

    /**
     * The operations on spans against the same ones minute by minute, on spans drawn at random.
     */
    public function testAgainstACountMinuteByMinute(): void
    {
        $random = new Randomizer(new Mt19937(20271226));

        for ($round = 0; $round < 300; ++$round) {
            [$a, $b] = [$this->draw($random), $this->draw($random)];
            [$mine, $theirs] = [$this->minutes($a), $this->minutes($b)];

            self::assertSame(array_values(array_intersect($mine, $theirs)), $this->minutes($a->intersect($b)), 'Round '.$round);
            self::assertSame(array_values(array_diff($mine, $theirs)), $this->minutes($a->without($b)), 'Round '.$round);
        }
    }

    private function draw(Randomizer $random): AvailabilityWindows
    {
        $intervals = [];

        for ($count = $random->getInt(0, 5); $count > 0; --$count) {
            $from = $random->getInt(0, 40);
            $intervals[] = Interval::ofTimestamps(60 * $from, 60 * ($from + $random->getInt(1, 15)), new DateTimeZone('UTC'));
        }

        return new AvailabilityWindows($intervals);
    }

    /**
     * @return list<int>
     */
    private function minutes(AvailabilityWindows $windows): array
    {
        $minutes = [];

        foreach ($windows->intervals as $interval) {
            array_push($minutes, ...range(intdiv($interval->from, 60), intdiv($interval->until, 60) - 1));
        }

        return $minutes;
    }
}

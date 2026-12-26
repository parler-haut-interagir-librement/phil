<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Application;

use Phil\BookingBundle\Application\SlotWeeks;
use Phil\BookingBundle\Application\View\SlotDay;
use Phil\BookingBundle\Application\View\SlotWeek;
use Phil\BookingBundle\Domain\ValueObject\AppointmentType;
use Phil\BookingBundle\Tests\Fixture\World;
use Phil\ReservationBundle\Application\Exception\NotFound;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(SlotWeeks::class)]
#[CoversClass(SlotDay::class)]
#[CoversClass(SlotWeek::class)]
final class SlotWeeksTest extends TestCase
{
    private World $world;

    private AppointmentType $type;

    protected function setUp(): void
    {
        $this->world = new World();
        $this->type = $this->world->types->get('consultation')->type;
    }

    public function testSevenDaysFromToday(): void
    {
        $week = $this->world->weeks->week($this->type);

        self::assertSame([30, 'America/Toronto', '2027-03-01', null, '2027-03-08'], [$week->minutes, $week->timezone, $week->first, $week->previous, $week->next]);
        self::assertSame(['2027-03-01', '2027-03-02', '2027-03-03', '2027-03-04', '2027-03-05', '2027-03-06', '2027-03-07'], $this->days($week));
        self::assertSame('00:00 America/Toronto', $week->days[0]->day->format('H:i e'));
        self::assertCount(16, $week->days[0]->slots);
        self::assertEquals(World::at('2027-03-01 09:00'), $week->days[0]->slots[0]->start);
        self::assertEquals(World::at('2027-03-01 17:00'), $week->days[0]->slots[15]->end);
        self::assertCount(8, $this->world->weeks->week($this->type, minutes: 60)->days[0]->slots);
    }

    public function testAStartNowOrPastIsNotListed(): void
    {
        $this->world->travel('2027-03-01 10:00');
        self::assertEquals(World::at('2027-03-01 10:30'), $this->world->weeks->week($this->type)->days[0]->slots[0]->start);

        $this->world->clock->modify('-1 second');
        self::assertEquals(World::at('2027-03-01 10:00'), $this->world->weeks->week($this->type)->days[0]->slots[0]->start);

        $this->world->travel('2027-03-01 17:00');
        self::assertSame('2027-03-02', $this->days($this->world->weeks->week($this->type))[0]);
    }

    /**
     * @return iterable<string, array{?string, string, ?string, ?string}>
     */
    public static function firstDays(): iterable
    {
        yield 'today' => ['2027-03-01', '2027-03-01', null, '2027-03-08'];
        yield 'tomorrow, its previous week cut at today' => ['2027-03-02', '2027-03-02', '2027-03-01', '2027-03-09'];
        yield 'in two weeks' => ['2027-03-15', '2027-03-15', '2027-03-08', '2027-03-22'];
        yield 'past' => ['2027-02-28', '2027-03-01', null, '2027-03-08'];
        yield 'no such day' => ['2027-02-30', '2027-03-01', null, '2027-03-08'];
        yield 'no day' => ['tomorrow', '2027-03-01', null, '2027-03-08'];
        yield 'a line after it' => ["2027-03-02\n", '2027-03-01', null, '2027-03-08'];
        yield 'text before it' => ['x2027-03-02', '2027-03-01', null, '2027-03-08'];
        yield 'nothing' => ['', '2027-03-01', null, '2027-03-08'];
        yield 'the last week with one after' => ['2028-02-23', '2028-02-23', '2028-02-16', '2028-03-01'];
        yield 'a week without one after' => ['2028-02-24', '2028-02-24', '2028-02-17', null];
        yield 'the day of a leap year' => ['2028-02-29', '2028-02-29', '2028-02-22', null];
        yield 'the last day' => ['2028-03-01', '2028-03-01', '2028-02-23', null];
        yield 'a day too far' => ['2028-03-02', '2027-03-01', null, '2027-03-08'];
    }

    #[DataProvider('firstDays')]
    public function testTheFirstDayAsked(?string $asked, string $first, ?string $previous, ?string $next): void
    {
        $week = $this->world->weeks->week($this->type, $asked);

        self::assertSame([$first, $previous, $next], [$week->first, $week->previous, $week->next]);
    }

    public function testAStartPastTheLastWeekIsNotReached(): void
    {
        $last = $this->world->clock->now()->modify('+373 days');

        self::assertFalse($this->world->weeks->reaches($last));
        self::assertTrue($this->world->weeks->reaches($last->modify('-1 second')));
    }

    public function testEveryDayOfAShortStepIsListed(): void
    {
        $this->world->anne->openOn(null);
        $week = $this->world->weeks->week($this->world->types->get('short')->type, '2027-03-02');

        self::assertSame(array_fill(0, 7, 288), array_map(static fn (SlotDay $day): int => \count($day->slots), $week->days));
    }

    public function testAnAppointmentMayEndAfterMidnightWhateverTheDay(): void
    {
        $this->world->anne->openOn(null);
        // The clocks go forward on Sunday 14 March: that day has 23 hours.
        $week = $this->world->weeks->week($this->type, '2027-03-08');

        self::assertSame([48, 48, 48, 48, 48, 48, 46], array_map(static fn (SlotDay $day): int => \count($day->slots), $week->days));

        foreach ($week->days as $day) {
            self::assertSame(['00:00', '23:30'], [$day->slots[0]->start->format('H:i'), array_last($day->slots)?->start->format('H:i')]);
            self::assertSame($day->day->format('Y-m-d'), array_last($day->slots)?->start->format('Y-m-d'));
        }

        self::assertSame([48, 48, 48, 48, 48, 48, 50], array_map(static fn (SlotDay $day): int => \count($day->slots), $this->world->weeks->week($this->type, '2027-11-01')->days));
    }

    public function testADayFullIsLeftOut(): void
    {
        $this->world->anne->openOn(array_fill(1, 7, [[540, 600]]));
        $this->world->bookings->book('consultation', World::at('2027-03-02 09:00'), World::guest(), 60);

        self::assertNotContains('2027-03-02', $this->days($this->world->weeks->week($this->type)));
    }

    public function testTheTimezoneIsTheResources(): void
    {
        self::assertSame('America/Toronto', $this->world->weeks->timezone($this->type));

        $this->expectException(NotFound::class);
        $this->world->weeks->timezone(new AppointmentType('gone', 'unknown', [30]));
    }

    /**
     * @return list<string>
     */
    private function days(SlotWeek $week): array
    {
        return array_map(static fn (SlotDay $day): string => $day->day->format('Y-m-d'), $week->days);
    }
}

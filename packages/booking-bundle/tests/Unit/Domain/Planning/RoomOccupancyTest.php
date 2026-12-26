<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Domain\Planning;

use DateTimeImmutable;
use DateTimeZone;
use Phil\BookingBundle\Domain\Planning\RoomOccupancy;
use Phil\BookingBundle\Domain\Planning\RoomTime;
use Phil\Reservation\Booking;
use Phil\Reservation\Interval;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RoomOccupancy::class)]
#[CoversClass(RoomTime::class)]
final class RoomOccupancyTest extends TestCase
{
    public function testTheMinutesTwoEngagementsShareAreCountedOnce(): void
    {
        $times = RoomOccupancy::of(['salle-a' => [$this->engagement('technique', '10:45', '11:15'), $this->engagement('atelier', '10:00', '11:00')]]);

        self::assertCount(1, $times);
        self::assertSame('salle-a', $times[0]->room);
        self::assertSame(75, $times[0]->minutes());
        self::assertSame(4500, $times[0]->seconds);
        self::assertSame(['atelier' => 3600, 'technique' => 1800], $times[0]->engagements);
    }

    public function testAnEngagementMovedToAnotherRoomCountsThere(): void
    {
        $times = RoomOccupancy::of([
            'salle-a' => [$this->engagement('atelier', '10:00', '11:00')],
            'salle-b' => [$this->engagement('technique', '10:45', '11:15')],
        ]);

        self::assertSame([['salle-a', 60], ['salle-b', 30]], array_map(static fn (RoomTime $time): array => [$time->room, $time->minutes()], $times));
    }

    public function testEngagementsApartAddUp(): void
    {
        $times = RoomOccupancy::of(['salle-a' => [
            $this->engagement('a', '09:00', '10:00'),
            $this->engagement('c', '13:00', '13:30'),
            $this->engagement('b', '10:00', '10:15'),
            $this->engagement('d', '09:10', '09:20'),
        ]]);

        self::assertSame(105, $times[0]->minutes());
    }

    public function testAnEngagementHeldWithinAnotherAddsNothing(): void
    {
        self::assertSame(120, RoomOccupancy::of(['salle-a' => [$this->engagement('a', '09:00', '11:00'), $this->engagement('b', '09:30', '10:00'), $this->engagement('c', '10:15', '10:45')]])[0]->minutes());
    }

    public function testEngagementsOfAGeneratorAreReadWhateverTheirKeys(): void
    {
        $engagements = (function (): iterable {
            yield 'salle' => $this->engagement('a', '09:00', '10:00');
            yield 'salle' => $this->engagement('b', '11:00', '11:30');
        })();

        self::assertSame(90, RoomOccupancy::of(['salle-a' => $engagements])[0]->minutes());
    }

    public function testAPartOfAMinuteIsNotAMinute(): void
    {
        $zone = new DateTimeZone('America/Toronto');
        $time = RoomOccupancy::of(['salle-a' => [new Booking('a', new Interval(new DateTimeImmutable('2026-12-12 09:00:00', $zone), new DateTimeImmutable('2026-12-12 09:01:59', $zone)))]])[0];

        self::assertSame(119, $time->seconds);
        self::assertSame(1, $time->minutes());
    }

    public function testARoomWithoutAnEngagementIsTakenNoTime(): void
    {
        $times = RoomOccupancy::of(['salle-a' => [], 7 => [$this->engagement('a', '09:00', '09:30')]]);

        self::assertSame(['salle-a', 0, []], [$times[0]->room, $times[0]->seconds, $times[0]->engagements]);
        self::assertSame('7', $times[1]->room);
    }

    private function engagement(string $id, string $from, string $until): Booking
    {
        $zone = new DateTimeZone('America/Toronto');

        return new Booking($id, new Interval(new DateTimeImmutable('2026-12-12 '.$from, $zone), new DateTimeImmutable('2026-12-12 '.$until, $zone)));
    }
}

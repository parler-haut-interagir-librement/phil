<?php

declare(strict_types=1);

namespace Phil\BookingBundle\Tests\Unit\Domain\Planning;

use DateTimeImmutable;
use DateTimeZone;
use Phil\BookingBundle\Domain\Exception\InvalidDefinition;
use Phil\BookingBundle\Domain\Planning\RoomShortage;
use Phil\BookingBundle\Domain\Planning\Shortage;
use Phil\Reservation\Booking;
use Phil\Reservation\Interval;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(RoomShortage::class)]
#[CoversClass(Shortage::class)]
#[CoversClass(InvalidDefinition::class)]
final class RoomShortageTest extends TestCase
{
    public function testTheTenMinutesThatNeedAThirdRoom(): void
    {
        $shortages = new RoomShortage(2)->find([
            $this->session('c', '13:50', '14:10'),
            $this->session('a', '13:00', '14:00'),
            $this->session('b', '13:30', '14:30'),
        ]);

        self::assertCount(1, $shortages);
        self::assertSame('2026-12-12 13:50', $shortages[0]->span->start->format('Y-m-d H:i'));
        self::assertSame('2026-12-12 14:00', $shortages[0]->span->end->format('Y-m-d H:i'));
        self::assertSame('America/Toronto', $shortages[0]->span->start->getTimezone()->getName());
        self::assertSame(1, $shortages[0]->missing);
        self::assertSame(['a', 'b', 'c'], $shortages[0]->sessions);
    }

    public function testASessionMovedToWhenAnotherEndsLeavesTwoRoomsEnough(): void
    {
        $sessions = [
            $this->session('a', '13:00', '14:00'),
            $this->session('b', '13:30', '14:30'),
            $this->session('c', '14:00', '14:20'),
        ];

        self::assertSame([], new RoomShortage(2)->find($sessions));
        self::assertSame(2, RoomShortage::needed($sessions));
    }

    public function testEachStretchIsReportedWithItsOwnSessions(): void
    {
        $shortages = new RoomShortage(1)->find([
            $this->session('a', '09:00', '10:00'),
            $this->session('b', '09:30', '10:30'),
            $this->session('c', '11:00', '12:00'),
            $this->session('d', '11:00', '11:30'),
            $this->session('e', '11:00', '11:15'),
        ]);

        self::assertCount(2, $shortages);
        self::assertSame(['09:30', '10:00', 1, ['a', 'b']], $this->read($shortages[0]));
        self::assertSame(['11:00', '11:30', 2, ['c', 'd', 'e']], $this->read($shortages[1]));
    }

    public function testAStretchWhoseLoadChangesStaysOneWithItsPeak(): void
    {
        $shortages = new RoomShortage(1)->find([
            $this->session('a', '09:00', '11:00'),
            $this->session('b', '09:00', '10:00'),
            $this->session('c', '09:30', '10:30'),
        ]);

        self::assertCount(1, $shortages);
        self::assertSame(['09:00', '10:30', 2, ['a', 'b', 'c']], $this->read($shortages[0]));
    }

    public function testASessionHoldsItsBookingsQuantityOfRooms(): void
    {
        $sessions = [new Booking('plenary', $this->span('09:00', '10:00'), 3), $this->session('a', '09:30', '10:30')];

        self::assertSame(4, RoomShortage::needed($sessions));
        self::assertSame(['09:30', '10:00', 1, ['plenary', 'a']], $this->read(new RoomShortage(3)->find($sessions)[0]));
    }

    public function testNoSessionNeedsNoRoom(): void
    {
        self::assertSame([], new RoomShortage(0)->find([]));
        self::assertSame(0, RoomShortage::needed([]));
    }

    public function testWithoutARoomEverySessionLacksOne(): void
    {
        self::assertSame(['09:00', '10:00', 1, ['a']], $this->read(new RoomShortage(0)->find([$this->session('a', '09:00', '10:00')])[0]));
    }

    public function testSessionsEndingTogetherFreeTheirRoomsTogether(): void
    {
        $shortages = new RoomShortage(0)->find([$this->session('a', '09:00', '10:00'), $this->session('b', '09:30', '10:00'), $this->session('c', '11:00', '11:30')]);

        self::assertSame([['09:00', '10:00', 2, ['a', 'b']], ['11:00', '11:30', 1, ['c']]], array_map($this->read(...), $shortages));
    }

    public function testANegativeCountOfRoomsIsRefused(): void
    {
        $this->expectException(InvalidDefinition::class);
        $this->expectExceptionMessageIs('A plan has zero rooms or more, not -1.');

        new RoomShortage(-1);
    }

    public function testSessionsOfAGeneratorAreRead(): void
    {
        $sessions = (function (): iterable {
            yield 'session' => $this->session('a', '09:00', '10:00');
            yield 'session' => $this->session('b', '09:00', '10:00');
        })();

        self::assertSame(['09:00', '10:00', 1, ['a', 'b']], $this->read(new RoomShortage(1)->find($sessions)[0]));
    }

    /**
     * @return array{string, string, int, list<string>}
     */
    private function read(Shortage $shortage): array
    {
        return [$shortage->span->start->format('H:i'), $shortage->span->end->format('H:i'), $shortage->missing, $shortage->sessions];
    }

    private function session(string $id, string $from, string $until): Booking
    {
        return new Booking($id, $this->span($from, $until));
    }

    private function span(string $from, string $until): Interval
    {
        $zone = new DateTimeZone('America/Toronto');

        return new Interval(new DateTimeImmutable('2026-12-12 '.$from, $zone), new DateTimeImmutable('2026-12-12 '.$until, $zone));
    }
}

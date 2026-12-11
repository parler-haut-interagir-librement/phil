<?php

declare(strict_types=1);

namespace Phil\DigitalSignage\Tests\Unit\Programme;

use DateTimeZone;
use Phil\DigitalSignage\Programme\NowAndNext;
use Phil\DigitalSignage\Programme\Programme;
use Phil\DigitalSignage\Programme\RoomNow;
use Phil\DigitalSignage\Programme\Talk;
use Phil\DigitalSignage\Tests\Support\Make;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Programme::class)]
#[CoversClass(Talk::class)]
#[CoversClass(NowAndNext::class)]
#[CoversClass(RoomNow::class)]
final class ProgrammeTest extends TestCase
{
    public function testTalksAreOrderedByStartThenRoomThenTitle(): void
    {
        $programme = new Programme('Con', new DateTimeZone('UTC'), ['B', 'A'], [
            Make::talk('1', 'A', '10:00', '11:00'),
            Make::talk('2', 'Z', '09:00', '10:00'),
            Make::talk('3', 'B', '10:00', '11:00', 'Zebra'),
            Make::talk('4', 'B', '10:00', '11:00', 'Aardvark'),
            Make::talk('5', 'Y', '10:00', '11:00'),
        ]);

        self::assertSame(['2', '4', '3', '1', '5'], $this->ids($programme->talks));
        self::assertSame(['4', '3'], $this->ids($programme->inRoom('B')));
        self::assertSame([], $programme->inRoom('C'));
    }

    public function testATalkIsOnFromItsStartUntilItsEnd(): void
    {
        $talk = Make::talk('1', 'A', '10:00', '11:00');

        self::assertFalse($talk->isOnAt(Make::at('09:59')));
        self::assertTrue($talk->isOnAt(Make::at('10:00')));
        self::assertTrue($talk->isOnAt(Make::at('10:59')));
        self::assertFalse($talk->isOnAt(Make::at('11:00')));
    }

    public function testTheNextChangeIsTheFirstStartOrEndAfterNow(): void
    {
        $programme = new Programme('Con', new DateTimeZone('UTC'), ['A', 'B'], [
            Make::talk('1', 'A', '10:00', '11:00'),
            Make::talk('2', 'B', '10:30', '12:00'),
        ]);

        self::assertEquals(Make::at('10:00'), $programme->nextChangeAfter(Make::at('09:00')));
        self::assertEquals(Make::at('10:30'), $programme->nextChangeAfter(Make::at('10:00')));
        self::assertEquals(Make::at('11:00'), $programme->nextChangeAfter(Make::at('10:30')));
        self::assertEquals(Make::at('12:00'), $programme->nextChangeAfter(Make::at('11:00')));
        self::assertNull($programme->nextChangeAfter(Make::at('12:00')));
    }

    public function testEachRoomShowsItsTalkUnderWayAndItsNext(): void
    {
        $programme = new Programme('Con', new DateTimeZone('UTC'), ['A', 'B', 'C'], [
            Make::talk('1', 'A', '09:00', '10:00'),
            Make::talk('2', 'A', '10:00', '11:00'),
            Make::talk('3', 'A', '11:30', '12:00'),
            Make::talk('4', 'A', '13:00', '14:00'),
            Make::talk('5', 'B', '09:30', '12:00'),
            Make::talk('6', 'B', '10:15', '10:45'),
            Make::talk('7', 'C', '10:30', '10:30'),
            Make::talk('8', 'C', '11:00', '11:30'),
        ]);

        $rooms = NowAndNext::of($programme, Make::at('10:30'));

        self::assertSame(['A', 'B', 'C'], array_map(static fn (RoomNow $room): string => $room->room, $rooms));
        self::assertSame(['2', '3'], [$rooms[0]->current?->id, $rooms[0]->next?->id]);
        self::assertSame(['6', null], [$rooms[1]->current?->id, $rooms[1]->next?->id]);
        self::assertSame([null, '8'], [$rooms[2]->current?->id, $rooms[2]->next?->id]);

        $rooms = NowAndNext::of($programme, Make::at('11:00'), ['B', 'A']);
        self::assertSame(['B', 'A'], array_map(static fn (RoomNow $room): string => $room->room, $rooms));
        self::assertSame(['5', null], [$rooms[0]->current?->id, $rooms[0]->next?->id]);
        self::assertSame([null, '3'], [$rooms[1]->current?->id, $rooms[1]->next?->id]);
    }

    public function testATalkAndARoomAsJsonValues(): void
    {
        $talk = new Talk('1', 'Opening', 'A', Make::at('10:00'), Make::at('11:00'), 'Welcome', 'Main', 'lecture', 'fr', ['Ada', 'Grace']);

        self::assertSame([
            'id' => '1',
            'title' => 'Opening',
            'subtitle' => 'Welcome',
            'room' => 'A',
            'track' => 'Main',
            'type' => 'lecture',
            'language' => 'fr',
            'speakers' => ['Ada', 'Grace'],
            'startsAt' => '2026-07-04T10:00:00+00:00',
            'endsAt' => '2026-07-04T11:00:00+00:00',
        ], $talk->toArray());
        self::assertSame(['room' => 'A', 'current' => $talk->toArray(), 'next' => null], new RoomNow('A', $talk, null)->toArray());
        self::assertSame(['room' => 'A', 'current' => null, 'next' => $talk->toArray()], new RoomNow('A', null, $talk)->toArray());
    }

    /**
     * @param list<Talk> $talks
     *
     * @return list<string>
     */
    private function ids(array $talks): array
    {
        return array_map(static fn (Talk $talk): string => $talk->id, $talks);
    }
}

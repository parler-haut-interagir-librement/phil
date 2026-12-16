<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Tests\Unit\Domain;

use DateTimeImmutable;
use DateTimeZone;
use Phil\LodgingBundle\Domain\BedKind;
use Phil\LodgingBundle\Domain\Exception\InvalidLodging;
use Phil\LodgingBundle\Domain\Identifier;
use Phil\LodgingBundle\Domain\LodgingNeed;
use Phil\LodgingBundle\Domain\RoomFeature;
use Phil\LodgingBundle\Domain\ValueObject\Bed;
use Phil\LodgingBundle\Domain\ValueObject\BedAssignment;
use Phil\LodgingBundle\Domain\ValueObject\Room;
use Phil\LodgingBundle\Domain\ValueObject\RoomBlock;
use Phil\LodgingBundle\Domain\ValueObject\StayDates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(Bed::class)]
#[CoversClass(Room::class)]
#[CoversClass(RoomBlock::class)]
#[CoversClass(BedKind::class)]
#[CoversClass(LodgingNeed::class)]
#[CoversClass(Identifier::class)]
final class RoomTest extends TestCase
{
    public function testADoubleBedSleepsTwoAndEveryOtherOne(): void
    {
        self::assertSame(2, BedKind::Double->sleeps());

        foreach ([BedKind::Single, BedKind::LowerBunk, BedKind::UpperBunk, BedKind::Cot] as $kind) {
            self::assertSame(1, $kind->sleeps(), $kind->value);
        }

        self::assertSame(2, new Bed('b1', BedKind::Double)->bookable()->capacity);
        self::assertSame(1, new Bed('b1')->bookable()->capacity);
        self::assertSame(BedKind::Single, new Bed('b1')->kind);
    }

    public function testAnUpperBunkIsRefusedOnlyToAGuestWhoCannotClimb(): void
    {
        $upper = new Bed('b1', BedKind::UpperBunk);
        $lower = new Bed('b2', BedKind::LowerBunk);

        self::assertFalse($upper->suits([LodgingNeed::NoUpperBunk]));
        self::assertTrue($upper->suits([LodgingNeed::Quiet]));
        self::assertTrue($upper->suits([]));
        self::assertTrue($lower->suits([LodgingNeed::NoUpperBunk]));
    }

    public function testEachNeedButTheBunkIsMetByAFeature(): void
    {
        self::assertNull(LodgingNeed::NoUpperBunk->feature());
        self::assertSame(RoomFeature::GroundFloor, LodgingNeed::GroundFloor->feature());
        self::assertSame(RoomFeature::StepFree, LodgingNeed::StepFree->feature());
        self::assertSame(RoomFeature::PrivateBathroom, LodgingNeed::PrivateBathroom->feature());
        self::assertSame(RoomFeature::Quiet, LodgingNeed::Quiet->feature());
        self::assertSame(
            [LodgingNeed::NoUpperBunk, LodgingNeed::StepFree, LodgingNeed::Quiet],
            LodgingNeed::sorted([LodgingNeed::Quiet, LodgingNeed::NoUpperBunk, LodgingNeed::StepFree, LodgingNeed::Quiet]),
        );
    }

    public function testARoomKeepsItsBedsAndItsFeaturesOnce(): void
    {
        $room = new Room('cabin-3', 'Cabin 3', [new Bed('b2'), new Bed('b1')], [RoomFeature::Quiet, RoomFeature::GroundFloor, RoomFeature::Quiet]);

        self::assertSame('cabin-3', $room->id);
        self::assertSame('Cabin 3', $room->label);
        self::assertSame(['b2', 'b1'], array_map(static fn (Bed $bed): string => $bed->id, $room->beds));
        self::assertSame([RoomFeature::GroundFloor, RoomFeature::Quiet], $room->features);
        self::assertSame('b1', $room->bed('b1')?->id);
        self::assertNull($room->bed('b3'));
    }

    public function testARoomMeetsTheNeedsItsFeaturesAndBedsAnswer(): void
    {
        $bunks = new Room('dorm', 'Dorm', [new Bed('up', BedKind::UpperBunk)], [RoomFeature::GroundFloor, RoomFeature::StepFree]);
        $quiet = new Room('quiet', 'Quiet', [new Bed('up', BedKind::UpperBunk), new Bed('low', BedKind::LowerBunk)], [RoomFeature::Quiet]);

        self::assertTrue($bunks->offers([LodgingNeed::GroundFloor, LodgingNeed::StepFree, LodgingNeed::NoUpperBunk]));
        self::assertFalse($bunks->meets([LodgingNeed::GroundFloor, LodgingNeed::NoUpperBunk]));
        self::assertTrue($bunks->meets([LodgingNeed::GroundFloor, LodgingNeed::StepFree]));
        self::assertFalse($bunks->offers([LodgingNeed::GroundFloor, LodgingNeed::Quiet]));
        self::assertFalse($bunks->meets([LodgingNeed::Quiet]));
        self::assertTrue($quiet->meets([LodgingNeed::Quiet, LodgingNeed::NoUpperBunk]));
        self::assertFalse($quiet->meets([LodgingNeed::PrivateBathroom]));
        self::assertTrue($quiet->meets([]));
    }

    /**
     * @return iterable<string, array{callable(): mixed, string}>
     */
    public static function wrongRooms(): iterable
    {
        yield 'an empty label' => [static fn (): Room => new Room('r1', '  ', [new Bed('b1')]), 'A room label is 1 to 100 characters on one line.'];
        yield 'a long label' => [static fn (): Room => new Room('r1', str_repeat('é', 101), [new Bed('b1')]), 'A room label is 1 to 100 characters on one line.'];
        yield 'a label on two lines' => [static fn (): Room => new Room('r1', "Cabin\n3", [new Bed('b1')]), 'A room label is 1 to 100 characters on one line.'];
        yield 'a label with a delete' => [static fn (): Room => new Room('r1', "Cabin\x7F", [new Bed('b1')]), 'A room label is 1 to 100 characters on one line.'];
        yield 'a label that is not UTF-8' => [static fn (): Room => new Room('r1', "Cabin \xE9", [new Bed('b1')]), 'A room label is 1 to 100 characters on one line.'];
        yield 'no bed' => [static fn (): Room => new Room('r1', 'Cabin', []), 'A room has 1 to 64 beds.'];
        yield 'too many beds' => [static fn (): Room => new Room('r1', 'Cabin', array_map(static fn (int $n): Bed => new Bed('b'.$n), range(1, 65))), 'A room has 1 to 64 beds.'];
        yield 'a bed twice' => [static fn (): Room => new Room('r1', 'Cabin', [new Bed('b1'), new Bed('b1')]), 'Room "r1" names a bed twice.'];
        yield 'a wrong room identifier' => [static fn (): Room => new Room('r 1', 'Cabin', [new Bed('b1')]), 'The room identifier is a letter or a digit, then up to 63 letters, digits, ".", "_" or "-".'];
        yield 'a wrong bed identifier' => [static fn (): Bed => new Bed('-b1'), 'The bed identifier is a letter or a digit, then up to 63 letters, digits, ".", "_" or "-".'];
        yield 'an empty block' => [static fn (): RoomBlock => new RoomBlock('k1', [], '2027-05-01'), 'Block "k1" holds at least one room.'];
        yield 'a room twice in a block' => [static fn (): RoomBlock => new RoomBlock('k1', ['r1', 'r1'], '2027-05-01'), 'Block "k1" names a room twice.'];
        yield 'a wrong room in a block' => [static fn (): RoomBlock => new RoomBlock('k1', ['r/1'], '2027-05-01'), 'The room identifier is a letter or a digit, then up to 63 letters, digits, ".", "_" or "-".'];
        yield 'a wrong block identifier' => [static fn (): RoomBlock => new RoomBlock('', ['r1'], '2027-05-01'), 'The block identifier is a letter or a digit, then up to 63 letters, digits, ".", "_" or "-".'];
        yield 'a wrong release date' => [static fn (): RoomBlock => new RoomBlock('k1', ['r1'], '2027-5-1'), 'A date is written YYYY-MM-DD and exists.'];
    }

    /**
     * @param callable(): mixed $build
     */
    #[DataProvider('wrongRooms')]
    public function testWrongRoomsAreRefused(callable $build, string $message): void
    {
        $this->expectException(InvalidLodging::class);
        $this->expectExceptionMessageIsOrContains($message);

        $build();
    }

    public function testTheLimitsOfARoomAreReachable(): void
    {
        $room = new Room('r1', str_repeat('é', 100), array_map(static fn (int $n): Bed => new Bed('b'.$n), range(1, 64)));

        self::assertCount(64, $room->beds);
    }

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function identifiers(): iterable
    {
        yield 'a digit' => ['7', true];
        yield 'the longest' => [str_repeat('a', 64), true];
        yield 'too long' => [str_repeat('a', 65), false];
        yield 'dots, dashes and underscores' => ['guest.7_b-2', true];
        yield 'a leading dot' => ['.guest', false];
        yield 'an e-mail address' => ['guest@example.org', false];
        yield 'a colon' => ['group:a', false];
        yield 'a new line at the end' => ["guest\n", false];
        yield 'an accent' => ['invité', false];
    }

    #[DataProvider('identifiers')]
    public function testTheIdentifierRule(string $value, bool $valid): void
    {
        try {
            self::assertSame($value, Identifier::check($value, 'guest'));
            self::assertTrue($valid);
        } catch (InvalidLodging $invalidLodging) {
            self::assertFalse($valid);
            self::assertSame('The guest identifier is a letter or a digit, then up to 63 letters, digits, ".", "_" or "-".', $invalidLodging->getMessage());
        }
    }

    public function testABlockGivesBackTheRoomsNobodySleepsInFromItsReleaseDate(): void
    {
        $block = new RoomBlock('hotel', ['r1', 'r2', 'r3'], '2027-05-01');
        $taken = [new BedAssignment('gn', 'g1', 'r2', 'b1', StayDates::of('2027-06-11', '2027-06-13'))];

        self::assertSame('hotel', $block->id);
        self::assertSame(['r1', 'r2', 'r3'], $block->rooms);
        self::assertSame([], $block->released($taken, new DateTimeImmutable('2027-04-30 23:59', new DateTimeZone('UTC'))));
        self::assertSame(['r1', 'r3'], $block->released($taken, new DateTimeImmutable('2027-05-01 00:00', new DateTimeZone('UTC'))));
        self::assertSame(['r1', 'r3'], $block->released($taken, new DateTimeImmutable('2027-06-01 08:00', new DateTimeZone('UTC'))));
        self::assertSame(['r1', 'r2', 'r3'], $block->released([], new DateTimeImmutable('2027-05-02')));
    }

    public function testTheReleaseDayIsReadInTheZoneOfToday(): void
    {
        $block = new RoomBlock('hotel', ['r1'], '2027-05-01');

        // 23:00 in Toronto on April 30 is already May 1 in UTC: the day the hotel and the organiser live in counts.
        self::assertSame([], $block->released([], new DateTimeImmutable('2027-04-30 23:00', new DateTimeZone('America/Toronto'))));
    }
}

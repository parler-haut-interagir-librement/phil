<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Tests\Unit\Domain;

use Phil\LodgingBundle\Domain\BedKind;
use Phil\LodgingBundle\Domain\BedRefusal;
use Phil\LodgingBundle\Domain\Exception\BedUnavailable;
use Phil\LodgingBundle\Domain\LodgingNeed;
use Phil\LodgingBundle\Domain\RoomFeature;
use Phil\LodgingBundle\Domain\Service\BedBoard;
use Phil\LodgingBundle\Domain\Service\RoommateGroups;
use Phil\LodgingBundle\Domain\ValueObject\Bed;
use Phil\LodgingBundle\Domain\ValueObject\BedAssignment;
use Phil\LodgingBundle\Domain\ValueObject\BedCheck;
use Phil\LodgingBundle\Domain\ValueObject\Room;
use Phil\LodgingBundle\Domain\ValueObject\Stay;
use Phil\LodgingBundle\Domain\ValueObject\StayDates;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BedBoard::class)]
#[CoversClass(BedCheck::class)]
#[CoversClass(BedUnavailable::class)]
#[CoversClass(RoommateGroups::class)]
final class BedBoardTest extends TestCase
{
    public function testAnEmptyBedIsGiven(): void
    {
        $check = $this->check($this->stay('g1'), $this->room(), 'single', []);

        self::assertTrue($check->allowed());
        self::assertSame([], $check->refusals);
        self::assertSame([], $check->conflicts);
    }

    public function testTwoGuestsFollowEachOtherInABedOnDifferentNights(): void
    {
        $friday = $this->stay('g1', '2027-06-11', '2027-06-12');
        $saturday = $this->stay('g2', '2027-06-12', '2027-06-13');
        $assignments = [$this->given($friday, 'single')];

        self::assertTrue($this->check($saturday, $this->room(), 'single', $assignments, [$friday, $saturday])->allowed());
    }

    public function testABedTakenOnANightIsRefusedWithWhoIsInIt(): void
    {
        $weekend = $this->stay('g1');
        $saturday = $this->stay('g2', '2027-06-12', '2027-06-13');
        $elsewhere = $this->stay('g3');
        $assignments = [$this->given($elsewhere, 'cot'), $this->given($weekend, 'single')];

        $check = $this->check($saturday, $this->room(), 'single', $assignments, [$weekend, $saturday, $elsewhere]);

        self::assertFalse($check->allowed());
        self::assertSame([BedRefusal::Occupied], $check->refusals);
        self::assertTrue($check->has(BedRefusal::Occupied));
        self::assertFalse($check->has(BedRefusal::UpperBunk));
        self::assertSame(['g1'], $check->conflicts);
    }

    public function testTheGuestsOwnBedIsTheOneReplaced(): void
    {
        $stay = $this->stay('g1');

        self::assertTrue($this->check($stay, $this->room(), 'single', [$this->given($stay, 'single')], [$stay])->allowed());
    }

    public function testTheSameBedNameInAnotherRoomIsAnotherBed(): void
    {
        $other = new Room('r2', 'Room 2', [new Bed('single')]);
        $stay = $this->stay('g1');
        $there = new BedAssignment('gn', 'g2', 'r2', 'single', StayDates::of('2027-06-11', '2027-06-13'));

        self::assertTrue($this->check($stay, $this->room(), 'single', [$there], [$stay])->allowed());
        self::assertFalse($this->check($stay, $other, 'single', [$there], [$stay])->allowed());
    }

    public function testADoubleBedIsSharedOnlyByGuestsWhoAskedEachOther(): void
    {
        $ana = $this->stay('ana', roommates: ['ben']);
        $ben = $this->stay('ben', roommates: ['ana']);
        $cleo = $this->stay('cleo', roommates: ['ana']);
        $assignments = [$this->given($ana, 'double')];
        $stays = [$ana, $ben, $cleo];

        self::assertTrue($this->check($ben, $this->room(), 'double', $assignments, $stays)->allowed());

        $check = $this->check($cleo, $this->room(), 'double', $assignments, $stays);
        self::assertSame([BedRefusal::SharedWithStranger], $check->refusals);
        self::assertSame(['ana'], $check->conflicts);
    }

    public function testADoubleBedIsNotSharedWithAGuestWhoseStayIsGone(): void
    {
        $ana = $this->stay('ana', roommates: ['ben']);
        $ben = $this->stay('ben', roommates: ['ana']);

        $check = $this->check($ben, $this->room(), 'double', [$this->given($ana, 'double')], [$ben]);

        self::assertSame([BedRefusal::SharedWithStranger], $check->refusals);
    }

    public function testADoubleBedLeftBeforeTheGuestArrivesIsNotShared(): void
    {
        $ana = $this->stay('ana', '2027-06-11', '2027-06-12');
        $cleo = $this->stay('cleo', '2027-06-12', '2027-06-13');

        self::assertTrue($this->check($cleo, $this->room(), 'double', [$this->given($ana, 'double')], [$ana, $cleo])->allowed());
    }

    public function testADoubleBedSleepsNoThird(): void
    {
        $ana = $this->stay('ana', roommates: ['ben', 'cleo']);
        $ben = $this->stay('ben', roommates: ['ana', 'cleo']);
        $cleo = $this->stay('cleo', roommates: ['ana', 'ben']);

        $check = $this->check($cleo, $this->room(), 'double', [$this->given($ana, 'double'), $this->given($ben, 'double')], [$ana, $ben, $cleo]);

        self::assertSame([BedRefusal::Occupied], $check->refusals);
        self::assertSame(['ana', 'ben'], $check->conflicts);
    }

    public function testEveryReasonIsGiven(): void
    {
        $stay = $this->stay('g1', needs: [LodgingNeed::NoUpperBunk, LodgingNeed::StepFree]);
        $other = $this->stay('g2');

        $check = $this->check($stay, $this->room(), 'upper', [$this->given($other, 'upper')], [$stay, $other]);

        self::assertSame([BedRefusal::NeedNotMet, BedRefusal::UpperBunk, BedRefusal::Occupied], $check->refusals);

        $exception = new BedUnavailable($check);
        self::assertSame($check, $exception->check);
        self::assertSame('The bed is refused: need_not_met, upper_bunk, occupied.', $exception->getMessage());
    }

    public function testAFeatureTheRoomOffersIsMet(): void
    {
        $stay = $this->stay('g1', needs: [LodgingNeed::Quiet, LodgingNeed::NoUpperBunk]);

        self::assertTrue($this->check($stay, $this->room(), 'single', [])->allowed());
    }

    private function room(): Room
    {
        return new Room('r1', 'Room 1', [
            new Bed('single'),
            new Bed('double', BedKind::Double),
            new Bed('upper', BedKind::UpperBunk),
            new Bed('cot', BedKind::Cot),
        ], [RoomFeature::Quiet]);
    }

    /**
     * @param list<LodgingNeed> $needs
     * @param list<string>      $roommates
     */
    private function stay(string $guest, string $arrival = '2027-06-11', string $departure = '2027-06-13', array $needs = [], array $roommates = []): Stay
    {
        return new Stay('gn', $guest, StayDates::of($arrival, $departure), $needs, $roommates);
    }

    private function given(Stay $stay, string $bed): BedAssignment
    {
        return new BedAssignment('gn', $stay->guest, 'r1', $bed, $stay->dates);
    }

    /**
     * @param list<BedAssignment> $assignments
     * @param list<Stay>          $stays
     */
    private function check(Stay $stay, Room $room, string $bed, array $assignments, array $stays = []): BedCheck
    {
        $sleeping = $room->bed($bed);
        self::assertNotNull($sleeping);

        return new BedBoard()->check($stay, $room, $sleeping, $assignments, $stays);
    }
}

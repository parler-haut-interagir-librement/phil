<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Tests\Unit\Domain;

use Phil\Assignment\Exception\InvalidProblem;
use Phil\Assignment\RankedRounds;
use Phil\Assignment\Seed;
use Phil\LodgingBundle\Domain\BedKind;
use Phil\LodgingBundle\Domain\LodgingNeed;
use Phil\LodgingBundle\Domain\RoomFeature;
use Phil\LodgingBundle\Domain\Service\LodgingPlanner;
use Phil\LodgingBundle\Domain\UnplacedReason;
use Phil\LodgingBundle\Domain\ValueObject\Bed;
use Phil\LodgingBundle\Domain\ValueObject\BedAssignment;
use Phil\LodgingBundle\Domain\ValueObject\LodgingPlan;
use Phil\LodgingBundle\Domain\ValueObject\Room;
use Phil\LodgingBundle\Domain\ValueObject\Stay;
use Phil\LodgingBundle\Domain\ValueObject\StayDates;
use Phil\LodgingBundle\Domain\ValueObject\UnplacedGuest;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LodgingPlanner::class)]
#[CoversClass(LodgingPlan::class)]
#[CoversClass(UnplacedGuest::class)]
final class LodgingPlannerTest extends TestCase
{
    public function testNobodyWaitingGivesAnEmptyPlan(): void
    {
        $stay = $this->stay('g1');
        $plan = $this->plan([$this->room('r1', 2)], [$stay], [$this->given($stay, 'r1', 'b1')]);

        self::assertSame([], $plan->assignments);
        self::assertSame([], $plan->unplaced);
        self::assertSame('seed-1', $plan->seed);
    }

    public function testGuestsGetTheRoomsTheyPreferred(): void
    {
        $plan = $this->plan(
            [$this->room('r1', 2), $this->room('r2', 2)],
            [$this->stay('g2', preferences: ['r2']), $this->stay('g1', preferences: ['r1', 'r2'])],
        );

        self::assertSame([['g1', 'r1', 'b1'], ['g2', 'r2', 'b1']], $this->beds($plan));
        self::assertSame([], $plan->unplaced);
        self::assertSame('gn', $plan->assignments[0]->event);
        self::assertTrue($plan->assignments[0]->dates->equals(StayDates::of('2027-06-11', '2027-06-13')));
    }

    public function testWithoutAPreferenceTheRoomsFillInTheirOrder(): void
    {
        $plan = $this->plan([$this->room('r2', 1), $this->room('r1', 2)], [$this->stay('g1'), $this->stay('g2'), $this->stay('g3')]);

        $rooms = array_map(static fn (BedAssignment $assignment): string => $assignment->room, $plan->assignments);
        sort($rooms);

        // Every guest ranks r2 first and r1 second: one gets r2, the others r1.
        self::assertSame(['r1', 'r1', 'r2'], $rooms);
        self::assertSame([], $plan->unplaced);
    }

    public function testRoomsTheGuestPreferredComeBeforeTheOthersEvenWhenLaterInOrder(): void
    {
        $plan = $this->plan([$this->room('r1', 1), $this->room('r2', 1), $this->room('r3', 1)], [$this->stay('g1', preferences: ['r3', 'r2'])]);

        self::assertSame([['g1', 'r3', 'b1']], $this->beds($plan));
    }

    public function testAGroupGoesWhereMostOfItsMembersAskedBeforeTheBestRank(): void
    {
        $plan = $this->plan(
            [$this->room('r1', 2), $this->room('r2', 2), $this->room('r3', 2)],
            [
                $this->stay('ana', roommates: ['ben'], preferences: ['r1', 'r3']),
                $this->stay('ben', roommates: ['ana'], preferences: ['r3']),
            ],
        );

        self::assertSame([['ana', 'r3', 'b1'], ['ben', 'r3', 'b2']], $this->beds($plan));
    }

    public function testGuestsWhoAskedEachOtherShareARoom(): void
    {
        $plan = $this->plan(
            [$this->room('r1', 1), $this->room('r2', 1), $this->room('r3', 2)],
            [$this->stay('ana', roommates: ['ben']), $this->stay('ben', roommates: ['ana']), $this->stay('cleo', roommates: ['ana'])],
        );

        self::assertSame([['ana', 'r3', 'b1'], ['ben', 'r3', 'b2'], ['cleo', 'r1', 'b1']], $this->beds($plan));
    }

    public function testAGroupTakesARoomLargeEnough(): void
    {
        $plan = $this->plan(
            [$this->room('r1', 1), $this->room('r2', 3)],
            [$this->stay('ana', roommates: ['ben']), $this->stay('ben', roommates: ['ana']), $this->stay('cleo'), $this->stay('dan')],
        );

        $beds = $this->beds($plan);

        self::assertSame([['ana', 'r2', 'b1'], ['ben', 'r2', 'b2']], \array_slice($beds, 0, 2));
        self::assertEqualsCanonicalizing(['r1', 'r2'], [$beds[2][1], $beds[3][1]]);
    }

    public function testNeedsChooseTheRooms(): void
    {
        $quiet = new Room('quiet', 'Quiet', [new Bed('b1')], [RoomFeature::Quiet]);
        $plan = $this->plan([$this->room('r1', 2), $quiet], [$this->stay('g1', needs: [LodgingNeed::Quiet]), $this->stay('g2', needs: [LodgingNeed::StepFree])]);

        self::assertSame([['g1', 'quiet', 'b1']], $this->beds($plan));
        self::assertEquals([new UnplacedGuest('g2', UnplacedReason::NoRoomMeetsNeeds)], $plan->unplaced);
    }

    public function testAGroupWhoseNeedsNoRoomLargeEnoughMeetsIsLeftOut(): void
    {
        $quiet = new Room('quiet', 'Quiet', [new Bed('b1')], [RoomFeature::Quiet]);
        $plan = $this->plan([$this->room('r1', 2), $quiet], [
            $this->stay('ana', needs: [LodgingNeed::Quiet], roommates: ['ben']),
            $this->stay('ben', roommates: ['ana']),
        ]);

        self::assertSame([], $plan->assignments);
        self::assertEquals([
            new UnplacedGuest('ana', UnplacedReason::NoRoomMeetsNeeds),
            new UnplacedGuest('ben', UnplacedReason::NoRoomMeetsNeeds),
        ], $plan->unplaced);
    }

    public function testAGroupLargerThanEveryRoomIsPlannedGuestByGuest(): void
    {
        $plan = $this->plan([$this->room('r1', 1), $this->room('r2', 1)], [$this->stay('ana', roommates: ['ben']), $this->stay('ben', roommates: ['ana'])]);

        self::assertSame(['r1', 'r2'], array_map(static fn (BedAssignment $assignment): string => $assignment->room, $plan->assignments));
        self::assertSame([], $plan->unplaced);
    }

    public function testGuestsLeftWhenTheRoomsAreFull(): void
    {
        $plan = $this->plan([$this->room('r1', 1)], [$this->stay('g1'), $this->stay('g2')]);

        self::assertCount(1, $plan->assignments);
        self::assertCount(1, $plan->unplaced);
        self::assertSame(UnplacedReason::NoRoomLeft, $plan->unplaced[0]->reason);
        self::assertNotSame($plan->assignments[0]->guest, $plan->unplaced[0]->guest);
    }

    public function testNoRoomAtAllLeavesEveryoneOut(): void
    {
        $plan = $this->plan([], [$this->stay('g2'), $this->stay('g1')]);

        self::assertSame([], $plan->assignments);
        self::assertEquals([new UnplacedGuest('g1', UnplacedReason::NoRoomMeetsNeeds), new UnplacedGuest('g2', UnplacedReason::NoRoomMeetsNeeds)], $plan->unplaced);
    }

    public function testGuestsWhoCannotClimbGetTheLowerBedsAndTheOthersTheUpperBunksFirst(): void
    {
        $bunks = new Room('bunks', 'Bunks', [
            new Bed('low-1', BedKind::LowerBunk),
            new Bed('up-1', BedKind::UpperBunk),
            new Bed('low-2', BedKind::LowerBunk),
            new Bed('up-2', BedKind::UpperBunk),
        ]);
        $plan = $this->plan([$bunks], [
            $this->stay('a', roommates: ['b', 'c', 'd']),
            $this->stay('b', roommates: ['a']),
            $this->stay('c', needs: [LodgingNeed::NoUpperBunk], roommates: ['a']),
            $this->stay('d', roommates: ['a']),
        ]);

        self::assertSame([['a', 'bunks', 'up-1'], ['b', 'bunks', 'up-2'], ['c', 'bunks', 'low-1'], ['d', 'bunks', 'low-2']], $this->beds($plan));
    }

    public function testAGroupNeedsAsManyLowerBedsAsItsMembersWhoCannotClimb(): void
    {
        $bunks = new Room('bunks', 'Bunks', [new Bed('low', BedKind::LowerBunk), new Bed('up', BedKind::UpperBunk)]);
        $singles = $this->room('singles', 2);
        $plan = $this->plan([$bunks, $singles], [
            $this->stay('ana', needs: [LodgingNeed::NoUpperBunk], roommates: ['ben'], preferences: ['bunks']),
            $this->stay('ben', needs: [LodgingNeed::NoUpperBunk], roommates: ['ana'], preferences: ['bunks']),
        ]);

        self::assertSame([['ana', 'singles', 'b1'], ['ben', 'singles', 'b2']], $this->beds($plan));
    }

    public function testAGuestWhoCannotClimbFindsNoLowerBedLeftWhenOthersTookThem(): void
    {
        $bunks = new Room('bunks', 'Bunks', [new Bed('low', BedKind::LowerBunk), new Bed('up', BedKind::UpperBunk)]);
        $plan = $this->plan([$bunks], [
            $this->stay('ana', needs: [LodgingNeed::NoUpperBunk]),
            $this->stay('ben', needs: [LodgingNeed::NoUpperBunk]),
        ]);

        self::assertCount(1, $plan->assignments);
        self::assertSame('low', $plan->assignments[0]->bed);
        self::assertCount(1, $plan->unplaced);
        self::assertContains($plan->unplaced[0]->reason, [UnplacedReason::NoLowerBed, UnplacedReason::NoRoomLeft]);
    }

    public function testAGuestLeftWithoutALowerBedLeavesTheUpperBunksToTheOthers(): void
    {
        $bunks = new Room('bunks', 'Bunks', [new Bed('low', BedKind::LowerBunk), new Bed('up-1', BedKind::UpperBunk), new Bed('up-2', BedKind::UpperBunk)]);
        $plan = new LodgingPlanner(new RankedRounds())->plan([$bunks], [
            $this->stay('zoe', needs: [LodgingNeed::StepFree]),
            $this->stay('ben', needs: [LodgingNeed::NoUpperBunk]),
            $this->stay('cleo', needs: [LodgingNeed::NoUpperBunk]),
            $this->stay('dan'),
        ], [], Seed::fromString('seed-1'));

        self::assertSame([['ben', 'bunks', 'low'], ['dan', 'bunks', 'up-1']], $this->beds($plan));
        self::assertEquals([
            new UnplacedGuest('cleo', UnplacedReason::NoLowerBed),
            new UnplacedGuest('zoe', UnplacedReason::NoRoomMeetsNeeds),
        ], $plan->unplaced);
    }

    public function testTheOrderOfTheStaysChangesNoPlan(): void
    {
        $rooms = [$this->room('r1', 1), $this->room('r2', 2), $this->room('r3', 2)];
        $stays = [
            $this->stay('g1', preferences: ['r1']),
            $this->stay('g2', preferences: ['r1']),
            $this->stay('g3', roommates: ['g4']),
            $this->stay('g4', roommates: ['g3']),
            $this->stay('g5', roommates: ['g6']),
            $this->stay('g6', roommates: ['g5']),
            $this->stay('g7'),
        ];

        foreach (['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'] as $seed) {
            $planner = new LodgingPlanner();

            self::assertEquals(
                $planner->plan($rooms, $stays, [], Seed::fromString($seed)),
                $planner->plan($rooms, array_reverse($stays), [], Seed::fromString($seed)),
                $seed,
            );
        }
    }

    public function testRoomsWithEveryBedTakenLeaveTheGuestOut(): void
    {
        $taken = $this->stay('ana');
        $plan = $this->plan([$this->room('r1', 1)], [$taken, $this->stay('ben')], [$this->given($taken, 'r1', 'b1')]);

        self::assertSame([], $plan->assignments);
        self::assertEquals([new UnplacedGuest('ben', UnplacedReason::NoRoomMeetsNeeds)], $plan->unplaced);
    }

    public function testTheBedsOfARoomGoInGuestOrder(): void
    {
        // The assignment lists a group's members together: Ana and Cleo before Ben.
        $plan = $this->plan([$this->room('r1', 3)], [$this->stay('cleo', roommates: ['ana']), $this->stay('ben'), $this->stay('ana', roommates: ['cleo'])]);

        self::assertSame([['ana', 'r1', 'b1'], ['ben', 'r1', 'b2'], ['cleo', 'r1', 'b3']], $this->beds($plan));
    }

    public function testTwoPlacementsInOneRoomShareItsLowerBeds(): void
    {
        // The assigner counts seats only: it may place two guests who cannot climb in a room with one lower bed.
        $bunks = new Room('bunks', 'Bunks', [new Bed('low', BedKind::LowerBunk), new Bed('up', BedKind::UpperBunk)]);
        $plan = new LodgingPlanner(new RankedRounds())->plan([$bunks], [
            $this->stay('ana', needs: [LodgingNeed::NoUpperBunk]),
            $this->stay('ben', needs: [LodgingNeed::NoUpperBunk]),
        ], [], Seed::fromString('seed-1'));

        self::assertSame([['ana', 'bunks', 'low']], $this->beds($plan));
        self::assertEquals([new UnplacedGuest('ben', UnplacedReason::NoLowerBed)], $plan->unplaced);
    }

    public function testABedTakenOnANightOfTheGuestsPlannedIsNotFree(): void
    {
        $room = $this->room('r1', 2);
        $early = $this->stay('early', '2027-06-09', '2027-06-12');
        $late = $this->stay('late', '2027-06-13', '2027-06-15');
        $during = $this->stay('during', '2027-06-12', '2027-06-14');
        $assignments = [$this->given($early, 'r1', 'b1'), $this->given($late, 'r1', 'b2')];

        $plan = $this->plan([$room], [$early, $late, $this->stay('g1'), $this->stay('g2')], $assignments);

        // b1 is taken on June 11, a night of the guests planned; b2 only from June 13, the day they leave.
        self::assertCount(1, $plan->assignments);
        self::assertSame('b2', $plan->assignments[0]->bed);
        self::assertCount(1, $plan->unplaced);

        $after = $this->plan([$room], [$early, $late, $during], [$this->given($early, 'r1', 'b1'), $this->given($late, 'r1', 'b2')]);
        self::assertSame([['during', 'r1', 'b1']], $this->beds($after));
    }

    public function testABedTakenInAnotherRoomUnderTheSameNameStaysFree(): void
    {
        $other = $this->stay('other');
        $plan = $this->plan([$this->room('r1', 1), $this->room('r2', 1)], [$other, $this->stay('g1', preferences: ['r1'])], [$this->given($other, 'r2', 'b1')]);

        self::assertSame([['g1', 'r1', 'b1']], $this->beds($plan));
    }

    public function testTheProblemIsCheckedByTheAssignment(): void
    {
        $this->expectException(InvalidProblem::class);

        $this->plan([$this->room('r1', 1), $this->room('r1', 1)], [$this->stay('g1')]);
    }

    public function testTheSamePlanComesBackForTheSameSeed(): void
    {
        $rooms = [$this->room('r1', 1), $this->room('r2', 1)];
        $stays = [$this->stay('g1', preferences: ['r1']), $this->stay('g2', preferences: ['r1']), $this->stay('g3', preferences: ['r1'])];

        self::assertEquals($this->plan($rooms, $stays), $this->plan($rooms, $stays));
    }

    public function testRoomsNumberedAsIdentifiersArePlanned(): void
    {
        $plan = $this->plan([$this->room('101', 1)], [$this->stay('g1')]);

        self::assertSame([['g1', '101', 'b1']], $this->beds($plan));
    }

    /**
     * @param list<Room>          $rooms
     * @param list<Stay>          $stays
     * @param list<BedAssignment> $assignments
     */
    private function plan(array $rooms, array $stays, array $assignments = []): LodgingPlan
    {
        return new LodgingPlanner()->plan($rooms, $stays, $assignments, Seed::fromString('seed-1'));
    }

    /**
     * @return list<array{string, string, string}>
     */
    private function beds(LodgingPlan $plan): array
    {
        return array_map(static fn (BedAssignment $assignment): array => [$assignment->guest, $assignment->room, $assignment->bed], $plan->assignments);
    }

    private function room(string $id, int $beds): Room
    {
        return new Room($id, 'Room '.$id, array_map(static fn (int $n): Bed => new Bed('b'.$n), range(1, $beds)));
    }

    /**
     * @param list<LodgingNeed> $needs
     * @param list<string>      $roommates
     * @param list<string>      $preferences
     */
    private function stay(string $guest, string $arrival = '2027-06-11', string $departure = '2027-06-13', array $needs = [], array $roommates = [], array $preferences = []): Stay
    {
        return new Stay('gn', $guest, StayDates::of($arrival, $departure), $needs, $roommates, $preferences);
    }

    private function given(Stay $stay, string $room, string $bed): BedAssignment
    {
        return new BedAssignment('gn', $stay->guest, $room, $bed, $stay->dates);
    }
}

<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Domain\Service;

use DateTimeImmutable;
use Phil\Assignment\Applicant;
use Phil\Assignment\Contract\Assigner;
use Phil\Assignment\Exception\AssignmentException;
use Phil\Assignment\Limits;
use Phil\Assignment\MinCostAssigner;
use Phil\Assignment\Problem;
use Phil\Assignment\Seed;
use Phil\Assignment\Slot;
use Phil\LodgingBundle\Domain\BedKind;
use Phil\LodgingBundle\Domain\LodgingNeed;
use Phil\LodgingBundle\Domain\UnplacedReason;
use Phil\LodgingBundle\Domain\ValueObject\Bed;
use Phil\LodgingBundle\Domain\ValueObject\BedAssignment;
use Phil\LodgingBundle\Domain\ValueObject\LodgingPlan;
use Phil\LodgingBundle\Domain\ValueObject\Room;
use Phil\LodgingBundle\Domain\ValueObject\Stay;
use Phil\LodgingBundle\Domain\ValueObject\UnplacedGuest;

/**
 * Gives a bed to every guest still without one, with phil/assignment: each room is a slot as large as its free beds,
 * each guest an applicant — or a group, for guests who asked each other — whose choices are the rooms that meet their
 * needs, the preferred first. The minimum-cost assigner places as many guests as can be placed, at the best ranks.
 *
 * The plan is careful rather than tight: a bed is free when no guest sleeps in it on any night of the guests planned,
 * and each guest planned takes a bed of their own, a double bed included. Within a room, the guests who cannot climb
 * are given the lower beds first, and the others the upper bunks first.
 */
final readonly class LodgingPlanner
{
    public function __construct(
        private Assigner $assigner = new MinCostAssigner(),
        private RoommateGroups $groups = new RoommateGroups(),
    ) {
    }

    /**
     * @param array<int, Room>    $rooms       the rooms of the event, in the order they are preferred when nobody chose
     * @param list<Stay>          $stays       the stays of the event
     * @param list<BedAssignment> $assignments the beds already given; their guests are not planned again
     *
     * @throws AssignmentException when the problem is past the limits or the work budget of phil/assignment
     */
    public function plan(array $rooms, array $stays, array $assignments, Seed $seed): LodgingPlan
    {
        $lodged = array_map(static fn (BedAssignment $assignment): string => $assignment->guest, $assignments);
        $waiting = [];

        foreach ($stays as $stay) {
            if (!\in_array($stay->guest, $lodged, true)) {
                $waiting[$stay->guest] = $stay;
            }
        }

        if ([] === $waiting) {
            return new LodgingPlan([], [], $seed->value);
        }

        if ([] === $rooms) {
            return $this->sorted([], array_map(static fn (string $guest): UnplacedGuest => new UnplacedGuest($guest, UnplacedReason::NoRoomMeetsNeeds), array_keys($waiting)), $seed);
        }
        $free = $this->freeBeds($rooms, $waiting, $assignments);
        $largest = max([1, ...array_map(\count(...), $free)]);
        $applicants = [];
        $grouped = [];

        foreach ($this->groups->of($waiting, $largest) as $members) {
            $applicants[] = Applicant::group(array_first($members), $members, $this->choices($rooms, $free, $members, $waiting));
            array_push($grouped, ...$members);
        }

        foreach ($waiting as $guest => $stay) {
            if (!\in_array($guest, $grouped, true)) {
                $applicants[] = Applicant::person($guest, $this->choices($rooms, $free, [$guest], $waiting));
            }
        }

        $slots = [];

        foreach ($rooms as $room) {
            $slots[] = new Slot($room->id, \count($free[$room->id]));
        }

        $problem = new Problem(
            $slots,
            $applicants,
            limits: new Limits(\count($rooms), \count($applicants), \count($rooms), $largest),
        );
        $result = $this->assigner->assign($problem, $seed);
        $unplaced = [];

        foreach ($result->unplaced as $left) {
            $reason = [] === $left->choices ? UnplacedReason::NoRoomMeetsNeeds : UnplacedReason::NoRoomLeft;

            foreach ($problem->applicant($left->applicant)->members as $guest) {
                $unplaced[] = new UnplacedGuest($guest, $reason);
            }
        }

        $given = [];

        foreach ($rooms as $room) {
            $guests = $result->membersOf($room->id);

            if ([] !== $guests) {
                $this->bed($room, $free[$room->id], $guests, $waiting, $given, $unplaced);
            }
        }

        return $this->sorted($given, $unplaced, $seed);
    }

    /**
     * @param list<BedAssignment> $given
     * @param list<UnplacedGuest> $unplaced
     */
    private function sorted(array $given, array $unplaced, Seed $seed): LodgingPlan
    {
        usort($given, static fn (BedAssignment $a, BedAssignment $b): int => strcmp($a->guest, $b->guest));
        usort($unplaced, static fn (UnplacedGuest $a, UnplacedGuest $b): int => strcmp($a->guest, $b->guest));

        return new LodgingPlan($given, $unplaced, $seed->value);
    }

    /**
     * The beds of each room no guest sleeps in on any night of the guests planned.
     *
     * @param array<int, Room>              $rooms
     * @param non-empty-array<string, Stay> $waiting
     * @param list<BedAssignment>           $assignments
     *
     * @return array<string, array<int, Bed>>
     */
    private function freeBeds(array $rooms, array $waiting, array $assignments): array
    {
        $from = min(array_map(static fn (Stay $stay): DateTimeImmutable => $stay->dates->arrival, $waiting));
        $until = max(array_map(static fn (Stay $stay): DateTimeImmutable => $stay->dates->departure, $waiting));
        $free = [];

        foreach ($rooms as $room) {
            $free[$room->id] = array_filter($room->beds, static fn (Bed $bed): bool => !array_any(
                $assignments,
                static fn (BedAssignment $assignment): bool => $assignment->isBed($room->id, $bed->id)
                    && $assignment->dates->arrival < $until
                    && $from < $assignment->dates->departure,
            ));
        }

        return $free;
    }

    /**
     * The rooms with free beds enough for the guests and every feature they need: those named by the most guests
     * first, then the lowest sum of the ranks they gave, then the order of the rooms.
     *
     * @param array<int, Room>               $rooms
     * @param array<string, array<int, Bed>> $free
     * @param list<string>                   $guests
     * @param array<string, Stay>            $waiting
     *
     * @return list<string>
     */
    private function choices(array $rooms, array $free, array $guests, array $waiting): array
    {
        $stays = array_map(static fn (string $guest): Stay => $waiting[$guest], $guests);
        $needs = LodgingNeed::sorted(array_merge(...array_map(static fn (Stay $stay): array => $stay->needs, $stays)));
        $climbless = \count(array_filter($stays, static fn (Stay $stay): bool => \in_array(LodgingNeed::NoUpperBunk, $stay->needs, true)));
        $scores = [];

        foreach ($rooms as $position => $room) {
            $beds = $free[$room->id];
            $lower = \count(array_filter($beds, static fn (Bed $bed): bool => BedKind::UpperBunk !== $bed->kind));

            if (!$room->offers($needs) || \count($beds) < \count($stays) || $lower < $climbless) {
                continue;
            }

            $ranks = array_filter(array_map(static fn (Stay $stay): ?int => $stay->rankOf($room->id), $stays), static fn (?int $rank): bool => null !== $rank);
            $scores[$room->id] = [\count($stays) - \count($ranks), array_sum($ranks), $position];
        }

        asort($scores);

        return array_map(strval(...), array_keys($scores));
    }

    /**
     * Gives each guest placed in the room a bed, in guest identifier order: the guests who cannot climb first, on the
     * lower beds; then the others, on the upper bunks first.
     *
     * @param array<int, Bed>     $beds     the free beds of the room
     * @param list<string>        $guests
     * @param array<string, Stay> $waiting
     * @param list<BedAssignment> $given
     * @param list<UnplacedGuest> $unplaced
     */
    private function bed(Room $room, array $beds, array $guests, array $waiting, array &$given, array &$unplaced): void
    {
        sort($guests, \SORT_STRING);
        $climbless = array_filter($guests, static fn (string $guest): bool => \in_array(LodgingNeed::NoUpperBunk, $waiting[$guest]->needs, true));
        $others = array_diff($guests, $climbless);
        $upperFirst = [
            ...array_filter($beds, static fn (Bed $bed): bool => BedKind::UpperBunk === $bed->kind),
            ...$beds,
        ];
        $taken = [];

        foreach ([...$climbless, ...$others] as $guest) {
            $stay = $waiting[$guest];
            $bed = array_find(
                \in_array($guest, $climbless, true) ? $beds : $upperFirst,
                static fn (Bed $bed): bool => !\in_array($bed->id, $taken, true) && $bed->suits($stay->needs),
            );

            if (!$bed instanceof Bed) {
                $unplaced[] = new UnplacedGuest($stay->guest, UnplacedReason::NoLowerBed);

                continue;
            }

            $taken[] = $bed->id;
            $given[] = new BedAssignment($stay->event, $stay->guest, $room->id, $bed->id, $stay->dates);
        }
    }
}

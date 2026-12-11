<?php

declare(strict_types=1);

namespace Phil\Shifts\Allocation;

use DateTimeImmutable;
use Override;
use Phil\Assignment\Applicant;
use Phil\Assignment\Exception\BudgetExceeded;
use Phil\Assignment\MinCostAssigner;
use Phil\Assignment\Placement;
use Phil\Assignment\Problem;
use Phil\Assignment\Seed;
use Phil\Assignment\Slot;
use Phil\Shifts\Exception\InvalidShift;
use Phil\Shifts\Exception\ShiftRefused;
use Phil\Shifts\Roster\Conflicts;
use Phil\Shifts\Roster\Place;
use Phil\Shifts\Roster\Roster;

/**
 * The places of simultaneous shifts — the stations of one time slot, each overlapping every other — allocated
 * together among their interested: a volunteer interested in several gets one of them at most, and as many places as
 * can be are filled. It is the minimum-cost flow of `phil/assignment`, the shifts its slots and the volunteers its
 * applicants, each ranking the shifts in the order they expressed their interest, so that among the allocations that
 * fill the most places the one that gives each their earliest choices wins. Who is left out when the interested
 * outnumber the places is drawn from a seed of the shifts' identifiers: the same rosters always allocate the same way.
 *
 * A volunteer already confirmed in one of the shifts is not given another; those allocated stay interested in the
 * other shifts, which `Conflicts` tells apart before any later allocation.
 */
final readonly class SimultaneousAllocation
{
    /** The most shifts allocated together: the choices a volunteer ranks in `phil/assignment`. */
    public const int MAX_SHIFTS = 20;

    public function __construct(
        private Conflicts $conflicts = new Conflicts(),
    ) {
    }

    /**
     * @param non-empty-list<Roster> $rosters
     *
     * @return non-empty-list<Roster> the rosters after the allocation, in the same order, with their events
     *
     * @throws InvalidShift   when the shifts are not 1 to 20 distinct shifts that overlap one another
     * @throws ShiftRefused   when a shift's places are not allocated by interest, or the shift is closed
     * @throws BudgetExceeded when the allocation takes more work than `phil/assignment` allows one
     */
    public function allocate(array $rosters, DateTimeImmutable $now): array
    {
        $this->assertSimultaneous($rosters);
        $chosen = $this->chosen($rosters);

        return array_map(
            static fn (int $index): Roster => $rosters[$index]->allocate(self::fixed($chosen[$index]), [], $now),
            array_keys($rosters),
        );
    }

    /**
     * @param non-empty-list<Roster> $rosters
     *
     * @throws InvalidShift
     */
    private function assertSimultaneous(array $rosters): void
    {
        if (\count($rosters) > self::MAX_SHIFTS) {
            throw InvalidShift::because(\sprintf('At most %d shifts are allocated together.', self::MAX_SHIFTS));
        }

        foreach ($rosters as $index => $roster) {
            foreach (\array_slice($rosters, $index + 1) as $other) {
                if ($roster->shift->id === $other->shift->id || [] === $this->conflicts->of($roster->shift, [$other->shift])) {
                    throw InvalidShift::because('Shifts allocated together are distinct and overlap one another.');
                }
            }
        }
    }

    /**
     * The volunteers each shift confirms, by the shift's index.
     *
     * @param non-empty-list<Roster> $rosters
     *
     * @return array<int, list<string>>
     */
    private function chosen(array $rosters): array
    {
        $confirmed = [];
        $interests = [];
        // By the volunteer: a key of digits turns into an integer, the value keeps the identifier.
        $names = [];

        foreach ($rosters as $index => $roster) {
            foreach ($roster->confirmed() as $place) {
                $confirmed[$place->volunteer] = $place->volunteer;
            }

            foreach ($roster->interested() as $place) {
                $interests[$place->volunteer][] = [$place->at, $index];
                $names[$place->volunteer] = $place->volunteer;
            }
        }

        // Opaque identifiers: a volunteer may be an e-mail address, which phil/assignment refuses as an identifier.
        $volunteers = [];
        $applicants = [];

        foreach ($interests as $volunteer => $choices) {
            if (isset($confirmed[$volunteer])) {
                continue;
            }

            sort($choices);
            $id = \sprintf('v%d', \count($volunteers));
            $volunteers[$id] = $names[$volunteer];
            $applicants[] = Applicant::person($id, array_map(static fn (array $choice): string => 's'.$choice[1], $choices));
        }

        $chosen = array_fill(0, \count($rosters), []);
        $shiftOf = [];
        $slots = [];

        foreach ($rosters as $index => $roster) {
            $shiftOf['s'.$index] = $index;
            $slots[] = new Slot('s'.$index, $roster->placesLeft());
        }

        $seed = Seed::fromString(hash('sha256', implode("\n", array_map(static fn (Roster $roster): string => $roster->shift->id, $rosters))));
        $assignment = new MinCostAssigner()->assign(new Problem($slots, $applicants), $seed);

        // The volunteers in the order the rosters list them, which their new places keep.
        foreach ($volunteers as $id => $volunteer) {
            $placement = $assignment->placementOf($id);

            if ($placement instanceof Placement) {
                $chosen[$shiftOf[$placement->slot]][] = $volunteer;
            }
        }

        return $chosen;
    }

    /**
     * The allocator that gives a roster the volunteers already chosen for it.
     *
     * @param list<string> $volunteers
     */
    private static function fixed(array $volunteers): InterestAllocator
    {
        return new readonly class($volunteers) implements InterestAllocator {
            /**
             * @param list<string> $volunteers
             */
            public function __construct(
                private array $volunteers,
            ) {
            }

            /**
             * @param non-empty-list<Place> $interested
             */
            #[Override]
            public function choose(array $interested, int $places, array $minutesHeld): array
            {
                return $this->volunteers;
            }
        };
    }
}

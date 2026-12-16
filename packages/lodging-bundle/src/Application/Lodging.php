<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Application;

use Phil\Assignment\Exception\AssignmentException;
use Phil\Assignment\Seed;
use Phil\LodgingBundle\Application\Contract\LodgingStore;
use Phil\LodgingBundle\Application\Contract\RoomInventory;
use Phil\LodgingBundle\Domain\Exception\BedUnavailable;
use Phil\LodgingBundle\Domain\Exception\InvalidLodging;
use Phil\LodgingBundle\Domain\Service\BedBoard;
use Phil\LodgingBundle\Domain\Service\LodgingPlanner;
use Phil\LodgingBundle\Domain\Service\RoomingList;
use Phil\LodgingBundle\Domain\ValueObject\Bed;
use Phil\LodgingBundle\Domain\ValueObject\BedAssignment;
use Phil\LodgingBundle\Domain\ValueObject\CoordinatorRow;
use Phil\LodgingBundle\Domain\ValueObject\IntakePolicy;
use Phil\LodgingBundle\Domain\ValueObject\LodgingEvent;
use Phil\LodgingBundle\Domain\ValueObject\LodgingPlan;
use Phil\LodgingBundle\Domain\ValueObject\Room;
use Phil\LodgingBundle\Domain\ValueObject\RoomBlock;
use Phil\LodgingBundle\Domain\ValueObject\RoomingRow;
use Phil\LodgingBundle\Domain\ValueObject\Stay;
use Psr\Clock\ClockInterface;

/**
 * The lodging of events: stays taken in as the intake policy allows, beds given by hand or by a plan, the two rooming
 * views, the rooms a hotel takes back, and the purge of everything personal some days after each event ends.
 */
final readonly class Lodging
{
    public const int DEFAULT_PURGE_AFTER_DAYS = 30;

    public function __construct(
        private LodgingStore $store,
        private RoomInventory $inventory,
        private ClockInterface $clock,
        private IntakePolicy $policy = new IntakePolicy(),
        private int $purgeAfterDays = self::DEFAULT_PURGE_AFTER_DAYS,
        private LodgingPlanner $planner = new LodgingPlanner(),
        private BedBoard $board = new BedBoard(),
        private RoomingList $list = new RoomingList(),
    ) {
        if ($purgeAfterDays < 0) {
            throw InvalidLodging::because('The purge comes 0 or more days after an event ends.');
        }
    }

    /**
     * Opens an event to stays, or moves its end date.
     *
     * @param string $endsOn the last day of the event, `YYYY-MM-DD`
     *
     * @throws InvalidLodging
     */
    public function open(string $event, string $endsOn): LodgingEvent
    {
        $lodgingEvent = new LodgingEvent($event, $endsOn);
        $this->store->saveEvent($lodgingEvent);

        return $lodgingEvent;
    }

    /**
     * Takes in or replaces a guest's stay. A bed already given that no longer fits the new nights or needs is given back.
     *
     * @throws InvalidLodging when the event is not open, the stay carries what the policy does not ask, or names a room
     *                        the event does not have
     */
    public function register(Stay $stay): void
    {
        $this->openEvent($stay->event);
        $this->policy->check($stay);
        $rooms = array_map(static fn (Room $room): string => $room->id, $this->inventory->rooms($stay->event));
        $unknown = array_diff($stay->preferences, $rooms);

        if ([] !== $unknown) {
            throw InvalidLodging::because(\sprintf('The event has no room "%s".', reset($unknown)));
        }

        $this->store->saveStay($stay);
        $assignment = $this->store->assignment($stay->event, $stay->guest);

        if ($assignment instanceof BedAssignment && (!$assignment->dates->equals($stay->dates) || !$this->fits($stay, $assignment->room, $assignment->bed))) {
            $this->store->removeAssignment($stay->event, $stay->guest);
        }
    }

    /**
     * Removes a guest's stay and bed, when they cancel.
     */
    public function withdraw(string $event, string $guest): void
    {
        $this->store->removeStay($event, $guest);
    }

    /**
     * Gives a guest a bed by hand, in place of the one they had.
     *
     * @throws InvalidLodging when the guest has no stay or the room or bed does not exist
     * @throws BedUnavailable when the bed is refused, with every reason
     */
    public function assign(string $event, string $guest, string $room, string $bed): BedAssignment
    {
        $stay = $this->stayOf($event, $guest);
        [$lodging, $sleeping] = $this->bedOf($event, $room, $bed);
        $check = $this->board->check($stay, $lodging, $sleeping, $this->store->assignments($event), $this->store->stays($event));

        if (!$check->allowed()) {
            throw new BedUnavailable($check);
        }

        $assignment = new BedAssignment($event, $guest, $room, $bed, $stay->dates);
        $this->store->saveAssignment($assignment);

        return $assignment;
    }

    public function unassign(string $event, string $guest): void
    {
        $this->store->removeAssignment($event, $guest);
    }

    /**
     * Gives a bed to every guest without one, in the rooms the hotel has not taken back, and keeps the beds given.
     *
     * @throws InvalidLodging      when the event is not open
     * @throws AssignmentException when the problem is past the limits or the work budget of phil/assignment
     */
    public function plan(string $event, Seed $seed): LodgingPlan
    {
        $this->openEvent($event);
        $released = $this->releasedRooms($event);
        $rooms = array_filter($this->inventory->rooms($event), static fn (Room $room): bool => !\in_array($room->id, $released, true));
        $plan = $this->planner->plan($rooms, $this->store->stays($event), $this->store->assignments($event), $seed);

        foreach ($plan->assignments as $assignment) {
            $this->store->saveAssignment($assignment);
        }

        return $plan;
    }

    /**
     * The reduced view, for hosts and the hotel.
     *
     * @return list<RoomingRow>
     */
    public function roomingList(string $event): array
    {
        return $this->list->forHosts($this->inventory->rooms($event), $this->store->assignments($event));
    }

    /**
     * The view of the lodging coordinator.
     *
     * @return list<CoordinatorRow>
     */
    public function coordinatorList(string $event): array
    {
        return $this->list->forCoordinator($this->inventory->rooms($event), $this->store->assignments($event), $this->store->stays($event));
    }

    /**
     * The rooms of the event's blocks the hotel takes back today.
     *
     * @return list<non-empty-string>
     */
    public function releasedRooms(string $event): array
    {
        $assignments = $this->store->assignments($event);
        $today = $this->clock->now();

        return array_values(array_unique(array_merge(...array_map(
            static fn (RoomBlock $block): array => $block->released($assignments, $today),
            $this->inventory->blocks($event),
        ))));
    }

    /**
     * Removes the stays and beds of every event that ended the set number of days ago or more, and the event itself.
     *
     * @return list<non-empty-string> the events purged
     */
    public function purgeEnded(): array
    {
        $today = $this->clock->now();
        $purged = [];

        foreach ($this->store->events() as $event) {
            if ($event->isDue($today, $this->purgeAfterDays)) {
                $this->store->purge($event->id);
                $purged[] = $event->id;
            }
        }

        return $purged;
    }

    private function openEvent(string $event): LodgingEvent
    {
        return $this->store->event($event) ?? throw InvalidLodging::because(\sprintf('Event "%s" is not open to lodging.', $event));
    }

    private function stayOf(string $event, string $guest): Stay
    {
        return $this->store->stay($event, $guest) ?? throw InvalidLodging::because('The guest has no stay for the event.');
    }

    /**
     * @return array{Room, Bed}
     */
    private function bedOf(string $event, string $room, string $bed): array
    {
        $lodging = array_find($this->inventory->rooms($event), static fn (Room $candidate): bool => $candidate->id === $room)
            ?? throw InvalidLodging::because(\sprintf('The event has no room "%s".', $room));
        $sleeping = $lodging->bed($bed) ?? throw InvalidLodging::because(\sprintf('Room "%s" has no bed "%s".', $room, $bed));

        return [$lodging, $sleeping];
    }

    private function fits(Stay $stay, string $room, string $bed): bool
    {
        try {
            [$lodging, $sleeping] = $this->bedOf($stay->event, $room, $bed);
        } catch (InvalidLodging) {
            return false;
        }

        return $this->board->check($stay, $lodging, $sleeping, $this->store->assignments($stay->event), $this->store->stays($stay->event))->allowed();
    }
}

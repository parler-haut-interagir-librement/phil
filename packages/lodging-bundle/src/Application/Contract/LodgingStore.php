<?php

declare(strict_types=1);

namespace Phil\LodgingBundle\Application\Contract;

use Phil\LodgingBundle\Domain\ValueObject\BedAssignment;
use Phil\LodgingBundle\Domain\ValueObject\LodgingEvent;
use Phil\LodgingBundle\Domain\ValueObject\Stay;

/**
 * Where the events, the stays of their guests and the beds given are kept. A guest has at most one stay and one bed
 * per event: saving another replaces it. Lists come in guest identifier order.
 */
interface LodgingStore
{
    /**
     * Opens the event, or moves its end date.
     */
    public function saveEvent(LodgingEvent $event): void;

    public function event(string $id): ?LodgingEvent;

    /**
     * @return list<LodgingEvent> in identifier order
     */
    public function events(): array;

    public function saveStay(Stay $stay): void;

    public function stay(string $event, string $guest): ?Stay;

    /**
     * @return list<Stay>
     */
    public function stays(string $event): array;

    /**
     * Removes the guest's stay and bed for the event.
     */
    public function removeStay(string $event, string $guest): void;

    public function saveAssignment(BedAssignment $assignment): void;

    public function assignment(string $event, string $guest): ?BedAssignment;

    /**
     * @return list<BedAssignment>
     */
    public function assignments(string $event): array;

    public function removeAssignment(string $event, string $guest): void;

    /**
     * The guest's stays across events, for an access request.
     *
     * @return list<Stay> in event identifier order
     */
    public function staysOf(string $guest): array;

    /**
     * @return list<BedAssignment> in event identifier order
     */
    public function assignmentsOf(string $guest): array;

    /**
     * Removes the guest's stays and beds across events.
     */
    public function forget(string $guest): void;

    /**
     * Removes the event, the stays of its guests and their beds.
     */
    public function purge(string $event): void;
}

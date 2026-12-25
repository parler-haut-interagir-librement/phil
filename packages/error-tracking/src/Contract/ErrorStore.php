<?php

declare(strict_types=1);

namespace Phil\ErrorTracking\Contract;

use Phil\ErrorTracking\ErrorEvent;
use Phil\ErrorTracking\ErrorGroup;

/**
 * Where the groups and their events are kept. Everything it receives has gone through the scrubber.
 *
 * A capture and a decision of the administration may meet on the same group: each has its own method, which writes its
 * own columns only, so that neither takes back what the other just wrote.
 */
interface ErrorStore
{
    /**
     * The group of a fingerprint, or `null` when none is kept.
     */
    public function find(string $fingerprint): ?ErrorGroup;

    /**
     * Writes the whole group, created or replaced, and keeps the event with it when one is given; a store may keep a
     * bounded number of events per group.
     */
    public function save(ErrorGroup $group, ?ErrorEvent $event = null): void;

    /**
     * Counts one more event of a known group and keeps it: adds one to the count kept, not to the one read, and moves
     * the last instant and release seen. The status is left as it is kept, but for a group the event brings back — see
     * {@see ErrorGroup::regressesOn()} — that is still resolved in the store, which regresses.
     *
     * @param ErrorGroup $group the group as `find()` gave it
     *
     * @return bool whether this very call made the group regress: of two events that race, one only is told so
     */
    public function addEvent(ErrorGroup $group, ErrorEvent $event): bool;

    /**
     * Writes the status of a group and the release it was resolved on, and nothing else; a group no longer kept stays
     * forgotten.
     */
    public function saveStatus(ErrorGroup $group): void;
}

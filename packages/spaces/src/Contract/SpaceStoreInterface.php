<?php

declare(strict_types=1);

namespace Phil\Spaces\Contract;

use Phil\Spaces\Exception\ConcurrentModification;
use Phil\Spaces\SpaceRef;
use Phil\Spaces\SpaceState;

/**
 * Where the spaces keep what they chose. An implementation keeps one state per space and saves it only when the
 * stored version is still the one read: a compare-and-set, by a row lock or a conditional update.
 */
interface SpaceStoreInterface
{
    /**
     * The state of the space, or null when it never chose anything.
     */
    public function find(SpaceRef $space): ?SpaceState;

    /**
     * Saves the state when the stored version is $expectedVersion (0 when nothing is stored yet).
     *
     * @throws ConcurrentModification when the space was saved by someone else since it was read
     */
    public function save(SpaceState $state, int $expectedVersion): void;

    /**
     * Forgets the space, when the group or the organization is deleted.
     */
    public function remove(SpaceRef $space): void;
}

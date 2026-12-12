<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Operation;

use Phil\CollabWhiteboard\Collaboration\Role;
use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;
use Phil\CollabWhiteboard\Scene;

/**
 * One change a participant makes to a board. The operations are applied in the order the server receives them, each
 * to the latest scene: the last change of an element wins, and an operation on an element another participant just
 * erased is refused or, for an erase or a move, changes nothing.
 */
interface Operation
{
    public function requiredRole(): Role;

    /**
     * @throws InvalidWhiteboard when the operation cannot apply to this scene
     */
    public function appliedTo(Scene $scene): Scene;

    /**
     * The operation as sent to the other participants, read back by Operations::fromArray().
     *
     * @return array<string, mixed>
     */
    public function toArray(): array;
}

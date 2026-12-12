<?php

declare(strict_types=1);

namespace Phil\CollabWhiteboard\Collaboration;

use Phil\CollabWhiteboard\Exception\InvalidWhiteboard;

/**
 * Someone on a board, as the application identified them. The id travels to the other participants with every change,
 * so it is an opaque identifier, never a name or an address.
 */
final readonly class Participant
{
    private const int MAX_ID_BYTES = 128;

    /**
     * @throws InvalidWhiteboard when the id is empty or longer than 128 bytes
     */
    public function __construct(
        public string $id,
        public Role $role,
    ) {
        if ('' === $id || \strlen($id) > self::MAX_ID_BYTES) {
            throw InvalidWhiteboard::because(\sprintf('The id of a participant has 1 to %d bytes.', self::MAX_ID_BYTES));
        }
    }
}

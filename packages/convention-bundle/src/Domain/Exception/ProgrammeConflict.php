<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Domain\Exception;

use RuntimeException;

/**
 * The programme refuses a session or a sign-up that would clash with what it already holds: a room with too few tables
 * left, a person already at a table at that time, a table that already has its game master.
 */
final class ProgrammeConflict extends RuntimeException implements ConventionException
{
    /**
     * @param list<string> $sessions the sessions it clashes with, by identifier
     */
    public function __construct(
        string $message,
        public readonly ConflictReason $reason,
        public readonly array $sessions = [],
    ) {
        parent::__construct($message);
    }

    /**
     * @param list<string> $sessions
     */
    public static function roomFull(string $room, int $free, array $sessions): self
    {
        return new self(\sprintf('The room "%s" has %d table(s) free in that slot.', mb_substr($room, 0, 64), $free), ConflictReason::RoomFull, $sessions);
    }

    /**
     * @param list<string> $sessions
     */
    public static function personBusy(array $sessions): self
    {
        return new self('The person already has a seat at a table at that time.', ConflictReason::PersonBusy, $sessions);
    }

    public static function alreadySignedUp(string $session): self
    {
        return new self('The person has already signed up for that session.', ConflictReason::AlreadySignedUp, [$session]);
    }

    public static function noGameMasterSeat(string $session): self
    {
        return new self('Every table of the session already has its game master.', ConflictReason::NoGameMasterSeat, [$session]);
    }
}

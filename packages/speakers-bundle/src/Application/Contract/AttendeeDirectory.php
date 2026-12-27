<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Application\Contract;

use Phil\SpeakersBundle\Application\Attendee;
use Phil\SpeakersBundle\Domain\Model\Talk;

/**
 * Who registered to a talk, as the application knows it: a programme, a workshop, a ticketing. The talk's `reference`
 * is the application's own identifier of the session.
 *
 * A speaker reads the names of the attendees, never their addresses. Give no address for an attendee who does not want
 * to be written to: no message reaches them.
 */
interface AttendeeDirectory
{
    public function count(Talk $talk): int;

    /**
     * The attendees after a given one, in a stable order.
     *
     * @param string|null $after the identifier of the last attendee read, `null` to start
     *
     * @return list<Attendee> at most `$limit`, none once all were read
     */
    public function attendees(Talk $talk, int $limit, ?string $after = null): array;

    /**
     * The attendee under this identifier, `null` when they are not registered to the talk, or no longer.
     */
    public function find(Talk $talk, string $attendee): ?Attendee;
}

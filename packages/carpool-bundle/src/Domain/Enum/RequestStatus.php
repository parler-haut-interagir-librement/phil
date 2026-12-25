<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Domain\Enum;

/**
 * Where a request for seats stands. One withdrawn is deleted: it has no status.
 */
enum RequestStatus: string
{
    /** The team of the event offered the place to someone waiting, who has not answered; the driver does not see it. */
    case Proposed = 'proposed';

    /** The passenger asks; the driver has not answered. */
    case Pending = 'pending';

    /** The passenger has their seats and sees the meeting point. */
    case Accepted = 'accepted';

    /** The driver said no, or took the seats back: the passenger does not ask for this ride again, unless the driver undoes it. */
    case Declined = 'declined';

    public function translationKey(): string
    {
        return 'status.'.$this->value;
    }
}

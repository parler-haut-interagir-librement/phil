<?php

declare(strict_types=1);

namespace Phil\AnnouncementBar;

/**
 * Which visitors an audience takes, by whether they are signed in.
 */
enum Visitors: string
{
    case Everyone = 'everyone';

    case SignedIn = 'signed-in';

    case Guests = 'guests';

    public function accepts(bool $signedIn): bool
    {
        return match ($this) {
            self::Everyone => true,
            self::SignedIn => $signedIn,
            self::Guests => !$signedIn,
        };
    }
}

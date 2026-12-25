<?php

declare(strict_types=1);

namespace Phil\IdentityClientBundle\Application\Refresh;

enum RefreshStatus: string
{
    /** The provider rotated the tokens. */
    case Refreshed = 'refreshed';
    /** The provider no longer honours the refresh token. */
    case Revoked = 'revoked';
    /** The provider surely did not process the refresh token, which can be presented again: the tokens stay as they are. */
    case Unavailable = 'unavailable';
    /**
     * A request is renewing the tokens, or did without learning or sharing the result: while this outcome lasts, the
     * refresh token is not presented again.
     */
    case Pending = 'pending';
}

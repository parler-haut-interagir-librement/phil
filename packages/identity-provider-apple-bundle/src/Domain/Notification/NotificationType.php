<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Domain\Notification;

/**
 * The kinds of server-to-server notification Apple sends about an Apple ID that signed in to the application.
 */
enum NotificationType: string
{
    /** The person stopped receiving mail through the private relay address. */
    case EmailDisabled = 'email-disabled';

    /** The person receives mail through the private relay address again. */
    case EmailEnabled = 'email-enabled';

    /** The person stopped using Sign in with Apple with the application. */
    case ConsentRevoked = 'consent-revoked';

    /** The person deleted their Apple ID. */
    case AccountDelete = 'account-delete';

    /**
     * Whether the sessions of the account linked to the subject end: the person no longer vouches for the link.
     */
    public function closesSessions(): bool
    {
        return self::ConsentRevoked === $this || self::AccountDelete === $this;
    }
}

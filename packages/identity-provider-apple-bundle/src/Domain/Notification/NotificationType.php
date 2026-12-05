<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Domain\Notification;

/**
 * The kinds of server-to-server notification Apple sends about an Apple ID that signed in to the application, as Apple
 * sends them: `account-deleted`, which Apple's documentation spelled `account-delete` until it was corrected.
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
    case AccountDeleted = 'account-deleted';

    /**
     * The kind a notification's `type` names, null for one this package does not know. `account-delete`, the name
     * Apple's documentation gave before its correction, is read as `account-deleted`: a notification Apple signed is
     * never ignored for the spelling of its type.
     */
    public static function fromApple(string $type): ?self
    {
        return 'account-delete' === $type ? self::AccountDeleted : self::tryFrom($type);
    }

    /**
     * Whether the sessions of the account linked to the subject end: the person no longer vouches for the link.
     */
    public function closesSessions(): bool
    {
        return self::ConsentRevoked === $this || self::AccountDeleted === $this;
    }
}

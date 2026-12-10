<?php

declare(strict_types=1);

namespace Phil\SearchConsole;

/**
 * What the account that reads may do on a property: a verified owner, a full or restricted user, or nothing yet.
 */
enum PermissionLevel: string
{
    case Owner = 'siteOwner';
    case FullUser = 'siteFullUser';
    case RestrictedUser = 'siteRestrictedUser';
    case Unverified = 'siteUnverifiedUser';

    /**
     * Whether the account may read the property's reports: every level but the unverified one.
     */
    public function canRead(): bool
    {
        return self::Unverified !== $this;
    }
}

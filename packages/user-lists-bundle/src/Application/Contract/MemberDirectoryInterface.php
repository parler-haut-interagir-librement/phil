<?php

declare(strict_types=1);

namespace Phil\UserListsBundle\Application\Contract;

use Phil\UserListsBundle\Application\MemberCard;

/**
 * How the application shows the members the pages name: without it, a page shows their identifiers.
 */
interface MemberDirectoryInterface
{
    /** The most members one call names. */
    public const int MAX_MEMBERS = 200;

    /**
     * The cards of these members, by identifier; a member who is gone, or whom the viewer may not see, is left out: only
     * the owner of a list then sees them on it, by their identifier, and the page to add them to a list answers 404.
     *
     * @param list<string> $members `MAX_MEMBERS` at most
     * @param string|null  $viewer  the signed-in member, or null
     *
     * @return array<array-key, MemberCard>
     */
    public function cards(array $members, ?string $viewer): array;
}

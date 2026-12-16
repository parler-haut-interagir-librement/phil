<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Application\Contract;

/**
 * The members as the pages know them: the one signed in, and the one an owner names as the recipient of an offer. Both
 * are the stable identifiers the application gives its members, never an email address, as phil/ownership-transfer
 * takes them.
 */
interface MemberDirectoryInterface
{
    /**
     * The member signed in, or null for a visitor.
     */
    public function current(): ?string;

    /**
     * The member the owner named in the offer form — a handle, a username, whatever the application lets them type —,
     * or null when it names nobody.
     */
    public function find(string $entered): ?string;
}

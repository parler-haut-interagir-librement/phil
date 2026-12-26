<?php

declare(strict_types=1);

namespace Phil\OrganizationsBundle\Application\Contract;

use Phil\OrganizationsBundle\Domain\ValueObject\MemberId;

/**
 * Keeps a copy of the memberships and roles in another module, the access model of `phil/access-bundle`. `UnitOfWork`
 * calls it before each transaction is committed: when it throws, the change is rolled back, so that a removal never
 * leaves behind the rights it was to take away.
 */
interface AccessPublisher
{
    /**
     * @param list<object> $events what the change is about to dispatch, in order
     */
    public function publish(array $events): void;

    /**
     * Takes away everything the member holds, in every tenant, whether or not a membership still says so.
     *
     * @param list<object> $events what their erasure is about to dispatch, in order
     */
    public function erase(MemberId $member, array $events): void;
}

<?php

declare(strict_types=1);

namespace Phil\ClassifiedsBundle\Application\Contract;

use Phil\Listings\MemberId;

/**
 * Which members the site has suspended. The ads of a suspended member leave the searches and take no response until
 * the suspension ends. Without a service, no member is suspended.
 */
interface SuspendedMembers
{
    public function isSuspended(MemberId $member): bool;
}

<?php

declare(strict_types=1);

namespace Phil\InboundMailBundle\Domain\Contract;

use Phil\InboundMailBundle\Domain\Routing\RouteMatch;

/**
 * The authors the application knows: a member, a customer, an address of a space. Asked only for an authenticated
 * author, with the route the message took, so that a space can know its own members only.
 */
interface SenderDirectoryInterface
{
    /**
     * @param string $address the author's address, normalized
     */
    public function knows(string $address, RouteMatch $route): bool;
}

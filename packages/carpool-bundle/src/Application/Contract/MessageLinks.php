<?php

declare(strict_types=1);

namespace Phil\CarpoolBundle\Application\Contract;

/**
 * Where a member writes to another, in the messages of the site: no address nor telephone number is ever shown.
 */
interface MessageLinks
{
    /**
     * The address of the page that writes to a member, `null` when there is none.
     */
    public function to(string $member): ?string;
}

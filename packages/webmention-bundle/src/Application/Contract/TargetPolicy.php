<?php

declare(strict_types=1);

namespace Phil\WebmentionBundle\Application\Contract;

use Phil\Url\Url;

/**
 * Which pages of the site accept mentions. The bundle's `HostTargetPolicy` accepts every page of the hosts it is
 * given; an application that knows its pages replaces it, to refuse an address no page answers.
 */
interface TargetPolicy
{
    public function accepts(Url $target): bool;
}

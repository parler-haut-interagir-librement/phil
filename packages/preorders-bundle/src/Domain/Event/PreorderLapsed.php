<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Event;

/**
 * The release is out but the deposit of the pre-order was never paid: its deferred sale is given up.
 */
final readonly class PreorderLapsed extends PreorderEvent
{
}

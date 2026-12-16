<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Application\Message;

/**
 * End the offers whose time ran out: what the schedule sends. It carries nothing.
 */
final readonly class ExpireOffers
{
}

<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Event;

/**
 * The buyer withdrew the pre-order before its release; what was paid is the application's to refund.
 */
final readonly class PreorderWithdrawn extends PreorderEvent
{
}

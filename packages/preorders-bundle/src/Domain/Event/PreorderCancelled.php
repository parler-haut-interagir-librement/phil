<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Event;

/**
 * The release was given up: the pre-order is cancelled, and what was paid is the application's to refund.
 * Dispatched again while `Preorders::confirmCancellation()` is not called: a listener refunds once per order number.
 */
final readonly class PreorderCancelled extends PreorderEvent
{
}

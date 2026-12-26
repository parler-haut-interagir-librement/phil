<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Event;

/**
 * The release is out but the deposit of the pre-order was never paid: its deferred sale is given up.
 * Dispatched again while `Preorders::confirmBilling()` is not called: a listener acts once per order number.
 */
final readonly class PreorderLapsed extends PreorderEvent
{
}

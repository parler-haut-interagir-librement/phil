<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Event;

/**
 * The release is out and the balance of the pre-order is called, or nothing remained to pay: its waiting lines may leave.
 * Dispatched again while `Preorders::confirmBilling()` is not called: a listener charges once per order number.
 */
final readonly class PreorderBilled extends PreorderEvent
{
}

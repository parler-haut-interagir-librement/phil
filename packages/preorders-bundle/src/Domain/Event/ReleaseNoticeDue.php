<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Event;

/**
 * The release is out: the application tells this buyer, by the order number, before the balance is called. The
 * balance waits for the notice period of the bundle; the buyer may withdraw meanwhile.
 */
final readonly class ReleaseNoticeDue extends PreorderEvent
{
}

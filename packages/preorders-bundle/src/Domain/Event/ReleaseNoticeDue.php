<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Event;

/**
 * The release is out: the application tells this buyer, by the order number, then calls `Preorders::confirmNotice()`.
 * The notice period of the bundle starts there, and the balance waits for its end; the buyer may withdraw meanwhile.
 * Dispatched again while the notice is not confirmed: a listener acts once per order number.
 */
final readonly class ReleaseNoticeDue extends PreorderEvent
{
}

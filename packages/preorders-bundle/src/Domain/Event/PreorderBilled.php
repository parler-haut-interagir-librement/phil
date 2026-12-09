<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Event;

/**
 * The release is out and the balance of the pre-order is called, or nothing remained to pay: its waiting lines may leave.
 */
final readonly class PreorderBilled extends PreorderEvent
{
}

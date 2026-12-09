<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Domain\Event;

/**
 * The order was placed as a pre-order of the release.
 */
final readonly class PreorderPlaced extends PreorderEvent
{
}

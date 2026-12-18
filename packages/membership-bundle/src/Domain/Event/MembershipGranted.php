<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Domain\Event;

/**
 * A membership was granted: bought, paid by a subscription's first period, given by hand or imported.
 */
final readonly class MembershipGranted extends MembershipEvent
{
}

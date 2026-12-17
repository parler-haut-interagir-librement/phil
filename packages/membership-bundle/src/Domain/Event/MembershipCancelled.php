<?php

declare(strict_types=1);

namespace Phil\MembershipBundle\Domain\Event;

/**
 * A membership was cancelled: by hand, or because the subscription that paid it ended.
 */
final readonly class MembershipCancelled extends MembershipEvent
{
}

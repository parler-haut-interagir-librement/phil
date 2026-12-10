<?php

declare(strict_types=1);

namespace Phil\LiveChat\Contract;

use DateTimeImmutable;

/**
 * Whether an agent may answer at a moment: the opening hours of the staff, a switch on the staff page, or both. A chat
 * opened outside goes to the offline hand-off.
 */
interface AvailabilityInterface
{
    public function isAvailableAt(DateTimeImmutable $moment): bool;
}

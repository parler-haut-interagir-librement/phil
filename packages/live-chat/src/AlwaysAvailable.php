<?php

declare(strict_types=1);

namespace Phil\LiveChat;

use DateTimeImmutable;
use Override;
use Phil\LiveChat\Contract\AvailabilityInterface;

/**
 * The default availability: an agent may always answer, and no chat is ever offline.
 */
final readonly class AlwaysAvailable implements AvailabilityInterface
{
    #[Override]
    public function isAvailableAt(DateTimeImmutable $moment): bool
    {
        return true;
    }
}

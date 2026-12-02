<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Exception;

use DomainException;

/**
 * The change would leave the group without an organizer: the last one neither leaves, is removed nor steps down
 * before another member is made an organizer.
 */
final class LastOrganizer extends DomainException implements GroupsExceptionInterface
{
    public static function of(string $group): self
    {
        return new self(\sprintf('The group "%s" keeps at least one organizer: make another member an organizer first.', $group));
    }
}

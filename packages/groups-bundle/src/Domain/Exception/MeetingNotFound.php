<?php

declare(strict_types=1);

namespace Phil\GroupsBundle\Domain\Exception;

use DomainException;

/**
 * No meeting goes by that identifier, or the person asking may not see the group that holds it.
 */
final class MeetingNotFound extends DomainException implements GroupsExceptionInterface
{
    public static function named(string $meeting): self
    {
        return new self(\sprintf('No meeting "%s" was found.', $meeting));
    }
}

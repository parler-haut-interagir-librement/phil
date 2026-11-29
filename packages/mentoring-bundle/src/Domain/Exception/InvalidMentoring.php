<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Exception;

use DomainException;

/**
 * A program, a profile, a mentorship, a meeting or a note given a value it cannot take, or asked for a change its state
 * does not allow.
 */
final class InvalidMentoring extends DomainException
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }
}

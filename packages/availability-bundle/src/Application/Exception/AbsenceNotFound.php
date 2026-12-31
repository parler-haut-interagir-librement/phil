<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Application\Exception;

use Phil\AvailabilityBundle\Domain\ValueObject\AbsenceId;
use RuntimeException;

/**
 * An absence that does not exist, or no longer does.
 */
final class AbsenceNotFound extends RuntimeException
{
    public static function of(AbsenceId $id): self
    {
        return new self(\sprintf('No absence "%s".', $id->toString()));
    }
}

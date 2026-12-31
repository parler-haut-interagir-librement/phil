<?php

declare(strict_types=1);

namespace Phil\AvailabilityBundle\Application\Exception;

use Phil\AvailabilityBundle\Domain\ValueObject\AbsenceId;
use RuntimeException;

/**
 * An absence someone else changed since it was read: nothing was written.
 */
final class AbsenceConflict extends RuntimeException
{
    public static function of(AbsenceId $id): self
    {
        return new self(\sprintf('The absence "%s" was changed meanwhile.', $id->toString()));
    }
}

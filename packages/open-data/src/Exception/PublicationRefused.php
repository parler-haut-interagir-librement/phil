<?php

declare(strict_types=1);

namespace Phil\OpenData\Exception;

use DomainException;

/**
 * A version that cannot be published or withdrawn: an unknown dataset, a day already published, past or to come, or
 * an aggregate of personal information whose anonymization is not, or no longer, established, or one of whose small
 * counts an earlier version gives away.
 */
final class PublicationRefused extends DomainException implements OpenDataException
{
    public static function because(string $reason): self
    {
        return new self(\sprintf('The publication is refused: %s.', $reason));
    }
}

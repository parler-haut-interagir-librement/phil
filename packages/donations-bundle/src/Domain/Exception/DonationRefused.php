<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Domain\Exception;

use DomainException;
use Phil\Ddd\Exception\DomainError;

/**
 * A fund, a goal, a donation or a monthly pledge that cannot be made or changed as asked.
 */
final class DonationRefused extends DomainException implements DomainError
{
    public static function because(string $reason): self
    {
        return new self($reason);
    }

    /**
     * The start of a value a refusal quotes: enough to recognise it, never a whole payload in a log.
     */
    public static function excerpt(string $value): string
    {
        return mb_substr($value, 0, 80);
    }
}

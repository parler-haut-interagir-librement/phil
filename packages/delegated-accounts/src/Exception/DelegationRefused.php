<?php

declare(strict_types=1);

namespace Phil\DelegatedAccounts\Exception;

use DomainException;

/**
 * A delegation that cannot be granted: the person who grants it lacks some of its rights, the subject is not a minor
 * for a guardian, or the actor is the subject.
 */
final class DelegationRefused extends DomainException implements DelegatedAccountsException
{
    /**
     * @param list<string> $missingRights the rights asked for that the grantor does not hold, to show before inviting
     */
    public function __construct(string $message, public readonly array $missingRights = [])
    {
        parent::__construct($message);
    }

    public static function because(string $reason): self
    {
        return new self(\sprintf('The delegation is refused: %s.', $reason));
    }

    /**
     * @param non-empty-list<string> $missingRights
     */
    public static function missingRights(array $missingRights): self
    {
        return new self(
            \sprintf('The delegation is refused: the grantor does not hold %s.', implode(', ', $missingRights)),
            $missingRights,
        );
    }
}

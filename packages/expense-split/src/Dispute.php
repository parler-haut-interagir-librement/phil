<?php

declare(strict_types=1);

namespace Phil\ExpenseSplit;

use DateTimeImmutable;
use Phil\ExpenseSplit\Exception\InvalidGroup;
use Phil\ExpenseSplit\Internal\Rules;

/**
 * A member's objection to an expense: until it is resolved, the expense counts in no balance and no settlement plan.
 */
final readonly class Dispute
{
    public const int MAX_REASON = 500;

    private function __construct(
        public string $memberId,
        public string $reason,
        public DateTimeImmutable $at,
    ) {
    }

    /**
     * @throws InvalidGroup when the member id or the reason breaks a rule
     */
    public static function of(string $memberId, string $reason, DateTimeImmutable $at): self
    {
        return new self(
            Rules::id($memberId, 'the member who disputes'),
            Rules::text($reason, 'the reason of a dispute', self::MAX_REASON),
            Rules::moment($at),
        );
    }
}

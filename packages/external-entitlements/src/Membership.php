<?php

declare(strict_types=1);

namespace Phil\ExternalEntitlements;

use DateTimeImmutable;
use DateTimeZone;
use Phil\ExternalEntitlements\Exception\InvalidEntitlement;
use Phil\ExternalEntitlements\Internal\Name;

/**
 * What an adapter read about one supporter: the status, the levels the platform says they hold (Patreon's tiers),
 * and the end of the period paid for when the platform says it.
 */
final readonly class Membership
{
    /** Patreon lets a campaign have far fewer tiers; a longer list is not a membership. */
    public const int MAX_LEVELS = 100;

    /**
     * @param list<string> $levels
     */
    private function __construct(
        public string $source,
        public string $memberId,
        public MembershipStatus $status,
        public array $levels,
        public ?DateTimeImmutable $paidThrough,
    ) {
    }

    /**
     * @param list<string> $levels each once
     *
     * @throws InvalidEntitlement when a name breaks its rule, a level repeats or there are too many
     */
    public static function of(string $source, string $memberId, MembershipStatus $status, array $levels = [], ?DateTimeImmutable $paidThrough = null): self
    {
        if (\count($levels) > self::MAX_LEVELS) {
            throw InvalidEntitlement::because(\sprintf('a membership has %d levels at most', self::MAX_LEVELS));
        }

        foreach ($levels as $level) {
            Name::id($level, 'level');
        }

        if (\count(array_unique($levels)) !== \count($levels)) {
            throw InvalidEntitlement::because('a level is listed twice');
        }

        return new self(
            Name::key($source, 'source'),
            Name::id($memberId, 'member id'),
            $status,
            $levels,
            $paidThrough?->setTimezone(new DateTimeZone('UTC')),
        );
    }
}

<?php

declare(strict_types=1);

namespace Phil\TrustLevels;

use DateInterval;
use DateTimeImmutable;
use Phil\TrustLevels\Exception\InvalidTrustLadder;

/**
 * One condition of a level, read on a member's activity: a count of acts at least or at most a value, or a membership
 * at least that long.
 *
 * The counts are what the application measures and gives, acts only — contributions approved, reports upheld, days of
 * participation —, never what a member reads.
 */
final readonly class Requirement
{
    public const int MAX_VALUE = 1_000_000_000;

    private function __construct(
        public RequirementKind $kind,
        public string $metric,
        public int $value,
        public ?DateInterval $duration,
    ) {
    }

    public static function atLeast(string $metric, int $value): self
    {
        return new self(RequirementKind::AtLeast, Identifier::ladderName($metric), self::value($value), null);
    }

    public static function atMost(string $metric, int $value): self
    {
        return new self(RequirementKind::AtMost, Identifier::ladderName($metric), self::value($value), null);
    }

    /**
     * A membership at least that long, written in ISO 8601: `P7D`.
     */
    public static function memberFor(string $duration): self
    {
        $interval = Duration::of($duration);

        return new self(RequirementKind::MemberFor, RequirementKind::MemberFor->value, Duration::seconds($interval), $interval);
    }

    public function isMetBy(Activity $activity, DateTimeImmutable $now): bool
    {
        return match ($this->kind) {
            RequirementKind::AtLeast => $activity->count($this->metric) >= $this->value,
            RequirementKind::AtMost => $activity->count($this->metric) <= $this->value,
            RequirementKind::MemberFor => $activity->joinedAt->add($this->duration ?? new DateInterval('PT0S')) <= $now,
        };
    }

    private static function value(int $value): int
    {
        if ($value < 0 || $value > self::MAX_VALUE) {
            throw InvalidTrustLadder::because(\sprintf('A requirement counts from 0 to %d.', self::MAX_VALUE));
        }

        return $value;
    }
}

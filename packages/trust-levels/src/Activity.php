<?php

declare(strict_types=1);

namespace Phil\TrustLevels;

use DateTimeImmutable;
use Phil\TrustLevels\Exception\InvalidTrustLevel;

/**
 * What the application measured of a member when it asks for an evaluation: when the member joined, and counts of acts
 * by metric name. A metric it does not give counts zero.
 */
final readonly class Activity
{
    public const int MAX_METRICS = 64;

    /** @var array<string, int> */
    public array $counts;

    /**
     * @param array<array-key, mixed> $counts
     */
    public function __construct(
        public DateTimeImmutable $joinedAt,
        array $counts = [],
    ) {
        if (\count($counts) > self::MAX_METRICS) {
            throw InvalidTrustLevel::because(\sprintf('An activity gives at most %d metrics.', self::MAX_METRICS));
        }

        $checked = [];

        foreach ($counts as $metric => $count) {
            if (!\is_int($count) || $count < 0) {
                throw InvalidTrustLevel::because(\sprintf('The metric "%s" counts a whole number from zero.', $metric));
            }

            $checked[Identifier::name((string) $metric)] = $count;
        }

        $this->counts = $checked;
    }

    public function count(string $metric): int
    {
        return $this->counts[$metric] ?? 0;
    }
}

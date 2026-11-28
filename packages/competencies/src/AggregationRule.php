<?php

declare(strict_types=1);

namespace Phil\Competencies;

use Phil\Competencies\Exception\InvalidFramework;

/**
 * The rule that makes a competency proficient from its children: all of them proficient, at least a number of them, or
 * never, the competency then being rated only directly. A competency without children is rated only directly,
 * whatever its rule. The written form is `all`, `at-least:N` or `manual`.
 */
final readonly class AggregationRule
{
    private function __construct(
        public AggregationKind $kind,
        public int $count,
    ) {
    }

    public static function all(): self
    {
        return new self(AggregationKind::All, 0);
    }

    /**
     * @param int $count from 1 to the framework's bound of competencies; at most the number of children, which the
     *                   framework checks
     */
    public static function atLeast(int $count): self
    {
        if ($count < 1 || $count > Framework::MAX_COMPETENCIES) {
            throw InvalidFramework::because(\sprintf('an aggregation rule asks for between 1 and %d children, not %d', Framework::MAX_COMPETENCIES, $count));
        }

        return new self(AggregationKind::AtLeast, $count);
    }

    public static function manual(): self
    {
        return new self(AggregationKind::Manual, 0);
    }

    /**
     * Reads `all`, `at-least:N` or `manual`, in any case and with spaces around.
     */
    public static function fromString(string $rule): self
    {
        $written = strtolower(trim($rule));

        if (1 === preg_match('/^at-least:([1-9]\d{0,5})\z/', $written, $match)) {
            return self::atLeast((int) $match[1]);
        }

        return match ($written) {
            'all' => self::all(),
            'manual' => self::manual(),
            default => throw InvalidFramework::because('an aggregation rule is written "all", "at-least:N" or "manual"'),
        };
    }

    public function toString(): string
    {
        return AggregationKind::AtLeast === $this->kind ? 'at-least:'.$this->count : $this->kind->value;
    }

    /**
     * Whether children of which `$proficient` out of `$total` are proficient make the competency proficient.
     */
    public function isMetBy(int $proficient, int $total): bool
    {
        return match ($this->kind) {
            AggregationKind::All => $total > 0 && $proficient >= $total,
            AggregationKind::AtLeast => $total > 0 && $proficient >= $this->count,
            AggregationKind::Manual => false,
        };
    }
}

<?php

declare(strict_types=1);

namespace Phil\Competencies\Plan;

/**
 * Where a person stands on one target: the level asked for — the scale's first proficient level when the target asks
 * for proficiency —, the level reached, if any, and whether the target is met.
 */
final readonly class TargetProgress
{
    public function __construct(
        public Target $target,
        public string $requiredLevel,
        public ?string $level,
        public bool $met,
    ) {
    }
}

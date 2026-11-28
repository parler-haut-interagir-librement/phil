<?php

declare(strict_types=1);

namespace Phil\Competencies;

/**
 * The state of one competency for one person: the level reached, if any; whether it is proficient; where that comes
 * from; the latest rating of the competency itself, if any; and how many of its children are proficient, out of how
 * many.
 */
final readonly class Proficiency
{
    public function __construct(
        public string $competencyId,
        public ?string $level,
        public bool $proficient,
        public ProficiencySource $source,
        public ?Rating $rating,
        public int $proficientChildren,
        public int $children,
    ) {
    }
}

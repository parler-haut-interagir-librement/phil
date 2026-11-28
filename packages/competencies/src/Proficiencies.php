<?php

declare(strict_types=1);

namespace Phil\Competencies;

use Countable;
use Override;
use Phil\Competencies\Exception\UnknownCompetency;

/**
 * The state of every competency of a framework for one person, in the order of the tree, and the ratings left aside:
 * those of a competency the framework does not hold, or at a level its scale does not hold.
 */
final readonly class Proficiencies implements Countable
{
    /**
     * @param array<string, Proficiency> $proficiencies by competency, in the order of the tree
     * @param list<Rating>               $ignored
     */
    public function __construct(
        public string $frameworkId,
        private array $proficiencies,
        public array $ignored = [],
    ) {
    }

    #[Override]
    public function count(): int
    {
        return \count($this->proficiencies);
    }

    /**
     * @throws UnknownCompetency when the framework does not hold the competency
     */
    public function of(string $competencyId): Proficiency
    {
        return $this->proficiencies[$competencyId] ?? throw UnknownCompetency::in($this->frameworkId, $competencyId);
    }

    public function isProficient(string $competencyId): bool
    {
        return $this->of($competencyId)->proficient;
    }

    /**
     * @return list<Proficiency>
     */
    public function all(): array
    {
        return array_values($this->proficiencies);
    }

    /**
     * The proficient competencies, in the order of the tree.
     *
     * @return list<Proficiency>
     */
    public function proficient(): array
    {
        return array_values(array_filter($this->proficiencies, static fn (Proficiency $proficiency): bool => $proficiency->proficient));
    }
}

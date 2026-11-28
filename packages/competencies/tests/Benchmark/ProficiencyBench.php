<?php

declare(strict_types=1);

namespace Phil\Competencies\Tests\Benchmark;

use DateTimeImmutable;
use Phil\Competencies\AggregationRule;
use Phil\Competencies\Competency;
use Phil\Competencies\Framework;
use Phil\Competencies\Import\CaseFrameworkReader;
use Phil\Competencies\ProficiencyCalculator;
use Phil\Competencies\Rating;
use Phil\Competencies\Scale;

/**
 * The two hot paths: the state of every competency of a framework of 5 460 competencies, six levels deep, for a person
 * holding 2 048 ratings, as a learner's page or a report reads it; and reading a CASE package of 1 364 items.
 */
final readonly class ProficiencyBench
{
    private Framework $framework;

    /** @var list<Rating> */
    private array $ratings;

    private string $package;

    private ProficiencyCalculator $calculator;

    private CaseFrameworkReader $reader;

    public function __construct()
    {
        $competencies = [];
        $items = [];
        $associations = [];
        $level = [null];

        for ($depth = 0; $depth < 6; ++$depth) {
            $next = [];

            foreach ($level as $parent) {
                for ($i = 0; $i < 4; ++$i) {
                    $id = (null === $parent ? 'c' : $parent.'.').$i;
                    $competencies[] = new Competency($id, 'Competency '.$id, $parent, rule: $depth < 5 && 1 === $i % 2 ? AggregationRule::atLeast(1) : null);
                    $next[] = $id;

                    if ($depth < 5) {
                        $items[] = ['identifier' => $id, 'fullStatement' => 'Competency '.$id];
                        $associations[] = ['associationType' => 'isChildOf', 'originNodeURI' => ['identifier' => $id], 'destinationNodeURI' => ['identifier' => $parent ?? 'doc']];
                    }
                }
            }

            $level = $next;
        }

        $this->ratings = $this->ratings($competencies);
        $this->framework = new Framework('bench', 'Bench', Scale::binary(), $competencies);
        $this->package = json_encode(['CFDocument' => ['identifier' => 'doc', 'title' => 'Bench'], 'CFItems' => $items, 'CFAssociations' => $associations], \JSON_THROW_ON_ERROR);
        $this->calculator = new ProficiencyCalculator();
        $this->reader = new CaseFrameworkReader();
    }

    /**
     * Every other leaf rated, half of them at the proficient level.
     *
     * @param list<Competency> $competencies
     *
     * @return list<Rating>
     */
    private function ratings(array $competencies): array
    {
        $ratings = [];

        foreach ($competencies as $index => $competency) {
            if (\count($competencies) - $index <= 4096 && 0 === $index % 2) {
                $ratings[] = new Rating($competency->id, 0 === $index % 4 ? 'proficient' : 'not-yet', new DateTimeImmutable('2026-11-27T12:00:00+00:00'));
            }
        }

        return $ratings;
    }

    public function benchEvaluateAFramework(): int
    {
        return \count($this->calculator->evaluate($this->framework, $this->ratings)->proficient());
    }

    public function benchReadACasePackage(): int
    {
        return \count($this->reader->read($this->package, Scale::binary())->framework);
    }
}

<?php

declare(strict_types=1);

namespace Phil\Competencies;

/**
 * The state of every competency of a framework for one person, from their ratings. The latest rating of a competency
 * counts — the later one in the list when two share an instant. A competency is proficient when that rating is at a
 * proficient level, or when its children meet its aggregation rule; it then reaches the higher of its rated level and
 * the scale's first proficient level. The tree is read from the leaves up, once: the time grows with the number of
 * competencies and ratings, never with the depth.
 *
 * The calculator keeps nothing between two calls.
 */
final readonly class ProficiencyCalculator
{
    /**
     * @param iterable<Rating> $ratings the ratings of one person, in any order
     */
    public function evaluate(Framework $framework, iterable $ratings): Proficiencies
    {
        $scale = $framework->scale;
        $latest = [];
        $ignored = [];

        foreach ($ratings as $rating) {
            if (!$framework->has($rating->competencyId) || !$scale->has($rating->level)) {
                $ignored[] = $rating;

                continue;
            }

            $current = $latest[$rating->competencyId] ?? null;

            if (null === $current || $current->ratedAt <= $rating->ratedAt) {
                $latest[$rating->competencyId] = $rating;
            }
        }

        $firstProficient = $scale->firstProficient()->code;
        $states = [];

        foreach (array_reverse($framework->competencies()) as $competency) {
            $children = $framework->children($competency->id);
            $proficientChildren = 0;

            foreach ($children as $child) {
                if ($states[$child->id]->proficient) {
                    ++$proficientChildren;
                }
            }

            $rating = $latest[$competency->id] ?? null;
            $rated = null !== $rating && $scale->isProficient($rating->level);
            $aggregated = !$rated && $competency->rule->isMetBy($proficientChildren, \count($children));

            $states[$competency->id] = new Proficiency(
                $competency->id,
                $aggregated ? $firstProficient : $rating?->level,
                $rated || $aggregated,
                match (true) {
                    $aggregated => ProficiencySource::Aggregated,
                    null !== $rating => ProficiencySource::Rated,
                    default => ProficiencySource::None,
                },
                $rating,
                $proficientChildren,
                \count($children),
            );
        }

        $ordered = [];

        foreach ($framework->competencies() as $competency) {
            $ordered[$competency->id] = $states[$competency->id];
        }

        return new Proficiencies($framework->id, $ordered, $ignored);
    }
}

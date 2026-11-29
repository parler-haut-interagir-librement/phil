<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Application;

use Phil\MentoringBundle\Domain\Model\Profile;
use Phil\MentoringBundle\Domain\Status\Role;

/**
 * Ranks the mentors of a program for a mentee by the criteria both declared, and nothing else.
 *
 * A mentor is suggested when they are open, have a place left, are someone else, share a language with the mentee
 * when both declare languages, and share a topic when the mentee declares topics. The mentors who share the most
 * topics come first; among them, those who hold the fewest mentorships, then by participant, so that the order is the
 * same from one call to the next. It runs in time proportional to the mentors given times their criteria.
 */
final readonly class Matcher
{
    /**
     * @param list<Profile>      $mentors  the candidates
     * @param array<string, int> $loads    the mentorships each mentor holds, by participant; none when absent
     * @param list<string>       $excluded the mentors left out: those already proposed to the mentee, say
     *
     * @return list<Suggestion> at most `$limit`
     */
    public function rank(Profile $mentee, array $mentors, array $loads, array $excluded, int $limit): array
    {
        $excluded = array_flip($excluded);
        $suggestions = [];

        foreach ($mentors as $mentor) {
            $suggestion = $this->suggestion($mentee, $mentor, $loads[$mentor->participant()] ?? 0, isset($excluded[$mentor->participant()]));

            if ($suggestion instanceof Suggestion) {
                $suggestions[] = $suggestion;
            }
        }

        usort($suggestions, static fn (Suggestion $a, Suggestion $b): int => [\count($b->sharedTopics), $a->load, $a->mentor->participant()] <=> [\count($a->sharedTopics), $b->load, $b->mentor->participant()]);

        return \array_slice($suggestions, 0, max(0, $limit));
    }

    private function suggestion(Profile $mentee, Profile $mentor, int $load, bool $excluded): ?Suggestion
    {
        if ($excluded || Role::Mentor !== $mentor->role() || !$mentor->isOpen() || $load >= $mentor->capacity() || $mentor->participant() === $mentee->participant()) {
            return null;
        }

        $languages = array_values(array_intersect($mentee->languages(), $mentor->languages()));

        if ([] === $languages && [] !== $mentee->languages() && [] !== $mentor->languages()) {
            return null;
        }

        $topics = array_values(array_intersect($mentee->topics(), $mentor->topics()));

        if ([] === $topics && [] !== $mentee->topics()) {
            return null;
        }

        return new Suggestion($mentor, $topics, $languages, $load);
    }
}

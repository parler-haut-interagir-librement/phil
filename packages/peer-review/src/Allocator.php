<?php

declare(strict_types=1);

namespace Phil\PeerReview;

use Phil\PeerReview\Exception\InvalidInput;
use Phil\PeerReview\Exception\Refused;
use Random\Engine\Xoshiro256StarStar;
use Random\Randomizer;

/**
 * The random allocation of reviewers, balanced both ways: every submission gets exactly as many reviewers as the
 * policy asks, and every author reviews exactly as many works. Nobody reviews their own work, nor the work of an author
 * they are in conflict with.
 *
 * The authors are shuffled into a circle, and each one reviews the works of the authors who follow them. The shuffle
 * draws from the seed: the same seed gives the same allocation, so that publishing the seed lets anyone check it was
 * not arranged, whatever order the submissions come in. When a shuffle breaks a conflict, the next one is tried, a
 * bounded number of times.
 */
final readonly class Allocator
{
    public const int MAX_SUBMISSIONS = 10_000;

    public const int MAX_SHUFFLES = 64;

    /**
     * @param list<Submission> $submissions one per author
     * @param list<Conflict>   $conflicts
     *
     * @return list<Allocation> work by work, in the order of the circle, then of the reviewers' places in it
     *
     * @throws InvalidInput when the seed is empty or an author has two submissions
     * @throws Refused      when there are too few submissions, or no shuffle avoids the conflicts
     */
    public function allocate(array $submissions, int $reviewsPerSubmission, string $seed, array $conflicts = []): array
    {
        if ('' === $seed || \strlen($seed) > 255) {
            throw InvalidInput::because('An allocation seed is 1 to 255 bytes.');
        }

        $count = \count($submissions);

        if ($count > self::MAX_SUBMISSIONS) {
            throw Refused::because(\sprintf('An allocation spreads at most %d submissions.', self::MAX_SUBMISSIONS));
        }

        if ($reviewsPerSubmission < 1 || $count <= $reviewsPerSubmission) {
            throw Refused::because(\sprintf('%d reviews per submission need at least %d submissions; there are %d.', $reviewsPerSubmission, $reviewsPerSubmission + 1, $count));
        }

        $authors = array_map(static fn (Submission $submission): string => $submission->author, $submissions);

        if (\count(array_unique($authors)) !== $count) {
            throw InvalidInput::because('An allocation spreads one submission per author.');
        }

        $forbidden = array_flip(array_map(static fn (Conflict $conflict): string => $conflict->key(), $conflicts));

        usort($submissions, static fn (Submission $a, Submission $b): int => strcmp($a->id, $b->id));

        for ($shuffle = 0; $shuffle < self::MAX_SHUFFLES; ++$shuffle) {
            $randomizer = new Randomizer(new Xoshiro256StarStar(hash('sha256', $shuffle.':'.$seed, true)));
            $circle = $randomizer->shuffleArray($submissions);
            $allocations = $this->around($circle, $reviewsPerSubmission, $forbidden);

            if (null !== $allocations) {
                return $allocations;
            }
        }

        throw Refused::because(\sprintf('No allocation avoids the declared conflicts after %d shuffles; allocate the conflicting works by hand.', self::MAX_SHUFFLES));
    }

    /**
     * @param list<Submission>   $circle
     * @param array<string, int> $forbidden the keys of the forbidden pairs
     *
     * @return list<Allocation>|null null when a reviewer is in conflict with an author
     */
    private function around(array $circle, int $reviewsPerSubmission, array $forbidden): ?array
    {
        $count = \count($circle);
        $allocations = [];

        foreach ($circle as $place => $submission) {
            for ($offset = 1; $offset <= $reviewsPerSubmission; ++$offset) {
                $reviewer = $circle[($place + $offset) % $count]->author;

                if (isset($forbidden[Conflict::keyOf($reviewer, $submission->author)])) {
                    return null;
                }

                $allocations[] = new Allocation($submission->activity, $submission->id, $reviewer);
            }
        }

        return $allocations;
    }
}

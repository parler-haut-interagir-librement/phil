<?php

declare(strict_types=1);

namespace Phil\Ranking;

use DateTimeImmutable;
use Phil\Ranking\Exception\InvalidInput;

/**
 * Computes the key of an entry in a sort, sorts entries by it, and explains it.
 *
 * A key is a float, higher first. It depends only on the entry, the policy and the instant passed as now, so that an
 * application may store it in a column, sort in its database, and refresh decaying keys in batches. Ties are broken
 * by the most recent publication, then by identifier, so that a list never shuffles between two reads.
 *
 * The ranker keeps no state between calls: one instance serves every request of a long-running worker.
 */
final readonly class Ranker
{
    private const float HOUR = 3_600.0;

    public function __construct(
        private RankingPolicy $policy = new RankingPolicy(),
    ) {
    }

    /**
     * The key of the entry in the sort, at the instant given as now.
     */
    public function key(Sort $sort, Entry $entry, DateTimeImmutable $now): float
    {
        $now = $now->getTimestamp();

        return match ($sort) {
            Sort::Hot => $this->hot($entry, $now),
            Sort::Active => $this->weight($entry) * $this->decay($this->hoursSince($this->bumpedAt($entry), $now)),
            Sort::Scaled => $this->hot($entry, $now) / $this->divisor($entry),
            Sort::Controversial => $this->controversy($entry),
            Sort::Top => $entry->score(),
            Sort::Best => $this->lowerBound($entry),
            Sort::New => $entry->publishedAt->getTimestamp(),
            Sort::NewComments => $this->bumpedAt($entry),
        };
    }

    /**
     * The entries sorted, those published before the period left out.
     *
     * @param iterable<Entry> $entries
     *
     * @return list<Ranked>
     *
     * @throws InvalidInput when there are more entries than the policy allows in one call
     */
    public function rank(Sort $sort, iterable $entries, DateTimeImmutable $now, Period $period = Period::All): array
    {
        $since = $period->since($now)?->getTimestamp();
        $kept = [];
        $keys = [];
        $published = [];
        $ids = [];
        $count = 0;

        foreach ($entries as $entry) {
            if (++$count > $this->policy->maxEntries) {
                throw InvalidInput::because(\sprintf('One call sorts at most %d entries.', $this->policy->maxEntries));
            }

            $at = $entry->publishedAt->getTimestamp();

            if (null !== $since && $at < $since) {
                continue;
            }

            $kept[] = $entry;
            $keys[] = $this->key($sort, $entry, $now);
            $published[] = $at;
            $ids[] = $entry->id;
        }

        // The columns sorted together in C: key and publication descending, identifier as bytes, then the order given.
        $order = array_keys($kept);
        array_multisort($keys, \SORT_DESC, \SORT_NUMERIC, $published, \SORT_DESC, \SORT_NUMERIC, $ids, \SORT_ASC, \SORT_STRING, $order, \SORT_ASC, \SORT_NUMERIC);

        $ranked = [];

        foreach ($order as $position => $index) {
            $ranked[] = new Ranked($kept[$index], $keys[$position], $position + 1);
        }

        return $ranked;
    }

    /**
     * The terms that make the entry's key in the sort.
     */
    public function explain(Sort $sort, Entry $entry, DateTimeImmutable $now): Explanation
    {
        $at = $now->getTimestamp();

        $terms = match ($sort) {
            Sort::Hot => $this->decayTerms($entry, 'age_hours', $this->hoursSince($entry->publishedAt->getTimestamp(), $at)),
            Sort::Active => $this->decayTerms($entry, 'hours_since_bump', $this->hoursSince($this->bumpedAt($entry), $at)),
            Sort::Scaled => [
                ...$this->decayTerms($entry, 'age_hours', $this->hoursSince($entry->publishedAt->getTimestamp(), $at)),
                'community_members' => $entry->communityMembers,
                'divisor' => $this->divisor($entry),
            ],
            Sort::Controversial => [
                'upvotes' => $entry->upvotes,
                'downvotes' => $entry->downvotes,
                'votes' => $entry->votes(),
                'balance' => $this->balance($entry),
            ],
            Sort::Best => ['upvotes' => $entry->upvotes, 'downvotes' => $entry->downvotes, 'confidence' => $this->policy->confidence],
            Sort::Top => ['score' => $entry->score()],
            Sort::New => ['published_at' => $entry->publishedAt->getTimestamp()],
            Sort::NewComments => ['bumped_at' => $this->bumpedAt($entry)],
        };

        return new Explanation($sort, $this->key($sort, $entry, $now), $terms);
    }

    /**
     * The instant after which the decaying keys of the entry are zero and stay so until it is bumped again. A key
     * stored before this instant needs refreshing; one stored after it does not.
     */
    public function refreshUntil(Entry $entry): DateTimeImmutable
    {
        return $entry->publishedAt->setTimestamp($this->bumpedAt($entry) + $this->seconds($this->policy->horizonHours));
    }

    /**
     * Whether a decaying key of the entry stored at the given instant is out of date.
     */
    public function needsRefresh(Entry $entry, DateTimeImmutable $refreshedAt): bool
    {
        return $refreshedAt->getTimestamp() < $this->refreshUntil($entry)->getTimestamp();
    }

    /**
     * The latest instant, as a timestamp, at which the entry was published or bumped by an activity within the bump
     * window.
     */
    private function bumpedAt(Entry $entry): int
    {
        $published = $entry->publishedAt->getTimestamp();
        $bumped = max($published, $entry->lastActivityAt?->getTimestamp() ?? $published);
        $window = $this->policy->bumpWindowHours;

        return null === $window ? $bumped : min($bumped, $published + $this->seconds($window));
    }

    private function hot(Entry $entry, int $now): float
    {
        return $this->weight($entry) * $this->decay($this->hoursSince($entry->publishedAt->getTimestamp(), $now));
    }

    /**
     * @return array<string, float|int>
     */
    private function decayTerms(Entry $entry, string $age, float $hours): array
    {
        return ['score' => $entry->score(), 'weight' => $this->weight($entry), $age => $hours, 'decay' => $this->decay($hours)];
    }

    /**
     * The weight of the score: its decimal logarithm after adding two, never below zero. A new entry without votes
     * weighs about 0.30; ten points weigh about 1.08 and a hundred about 2.01; a score of −1 or less weighs nothing.
     */
    private function weight(Entry $entry): float
    {
        return log10(max(1, $entry->score() + 2));
    }

    /**
     * Halved every half-life, and zero from the horizon on.
     */
    private function decay(float $hours): float
    {
        if ($hours >= $this->policy->horizonHours) {
            return 0.0;
        }

        return 0.5 ** ($hours / $this->policy->halfLifeHours);
    }

    private function hoursSince(int $from, int $now): float
    {
        return max(0, $now - $from) / self::HOUR;
    }

    /**
     * The decimal logarithm of ten plus the community's members: 1 for an unknown or empty community, 2 for ninety
     * members, 4 for about ten thousand.
     */
    private function divisor(Entry $entry): float
    {
        return log10(10 + $entry->communityMembers);
    }

    /**
     * The smaller side of the votes divided by the larger, 1 when they are even, 0 when one side has none.
     */
    private function balance(Entry $entry): float
    {
        $larger = max($entry->upvotes, $entry->downvotes);

        return 0 === $larger ? 0.0 : min($entry->upvotes, $entry->downvotes) / $larger;
    }

    /**
     * Every vote raised to the power of the balance: many votes evenly split come first; an entry that nobody
     * opposes, or that nobody supports, is not controversial.
     */
    private function controversy(Entry $entry): float
    {
        $balance = $this->balance($entry);

        return 0.0 === $balance ? 0.0 : $entry->votes() ** $balance;
    }

    /**
     * The lower bound of the Wilson score interval of the share of votes for, at the policy's confidence.
     */
    private function lowerBound(Entry $entry): float
    {
        $votes = $entry->votes();

        if (0 === $votes) {
            return 0.0;
        }

        $z = $this->policy->confidence;
        $share = $entry->upvotes / $votes;
        $z2 = $z * $z;

        return ($share + $z2 / (2 * $votes) - $z * sqrt(($share * (1 - $share) + $z2 / (4 * $votes)) / $votes)) / (1 + $z2 / $votes);
    }

    private function seconds(float $hours): int
    {
        return (int) round($hours * self::HOUR);
    }
}

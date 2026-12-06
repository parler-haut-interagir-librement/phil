<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Application;

use Phil\SeriesBundle\Domain\Model\Entry;
use Phil\SeriesBundle\Domain\Model\Season;
use Phil\SeriesBundle\Domain\Model\Series;

/**
 * A series as its table of contents shows it: its seasons by place, when it has some, and its entries by place.
 */
final readonly class TableOfContents
{
    /**
     * @param list<Season> $seasons
     * @param list<Entry>  $entries
     */
    public function __construct(
        public Series $series,
        public array $seasons,
        public array $entries,
    ) {
    }

    /**
     * The entries of a season, by place.
     *
     * @return list<Entry>
     */
    public function entriesOf(Season $season): array
    {
        return array_values(array_filter($this->entries, static fn (Entry $entry): bool => $entry->seasonId() === $season->id()));
    }

    /**
     * The place of the entry in its season, from 1, or in the series when it has no season: "season 2, episode 3".
     */
    public function numberInSeason(Entry $entry): int
    {
        $number = 0;

        foreach ($this->entries as $other) {
            if ($other->seasonId() === $entry->seasonId()) {
                ++$number;
            }

            if ($other->id() === $entry->id()) {
                return $number;
            }
        }

        return 0;
    }
}

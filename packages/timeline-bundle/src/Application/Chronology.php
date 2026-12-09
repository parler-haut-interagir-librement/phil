<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Application;

use Phil\TimelineBundle\Domain\Contract\EntrySourceInterface;
use Phil\TimelineBundle\Domain\Exception\InvalidTimeline;
use Phil\TimelineBundle\Domain\Exception\TimelineNotFound;

/**
 * Puts the entries of a timeline in order: it reads each of its sources, at most one entry more than the timeline
 * shows from each, sorts them by date, and keeps as many as the timeline shows.
 *
 * Entries sort by {@see \Phil\TimelineBundle\Domain\FuzzyDate::compare()}; two entries of the same date keep the
 * order of the timeline's sources, then the order each source gave. A source that gives an identifier twice keeps the
 * first.
 */
final class Chronology
{
    /** @var array<string, EntrySourceInterface>|null */
    private ?array $sources = null;

    /**
     * @param iterable<EntrySourceInterface> $registered the sources, each under the name it gives
     */
    public function __construct(
        private readonly TimelineCatalog $catalog,
        private readonly iterable $registered = [],
    ) {
    }

    /**
     * @throws TimelineNotFound when no timeline has that name
     * @throws InvalidTimeline  when the timeline names a source no service gives
     */
    public function view(string $name): TimelineView
    {
        $timeline = $this->catalog->get($name);
        $limit = $timeline->maxEntries;
        $items = [];

        foreach ($timeline->sources as $sourceName) {
            $source = $this->sources()[$sourceName] ?? throw InvalidTimeline::because(\sprintf('The timeline "%s" reads the source "%s", which no service gives.', $name, $sourceName));
            $kept = [];
            $read = 0;

            foreach ($source->entries($name, $limit + 1) as $entry) {
                $kept[$entry->id] ??= new Item($name, $sourceName, $entry, null === $entry->thread ? null : $timeline->thread($entry->thread));

                if (++$read > $limit) {
                    break;
                }
            }

            foreach ($kept as $item) {
                $items[] = $item;
            }
        }

        usort($items, static fn (Item $a, Item $b): int => $a->entry->date->compare($b->entry->date));

        return new TimelineView($timeline, \array_slice($items, 0, $limit), \count($items) > $limit);
    }

    /**
     * The timeline told by place.
     *
     * @throws TimelineNotFound when no timeline has that name
     * @throws InvalidTimeline  when the timeline names a source no service gives
     */
    public function chronicle(string $name): ChronicleView
    {
        return new ChronicleView($this->view($name));
    }

    /**
     * @return array<string, EntrySourceInterface>
     */
    private function sources(): array
    {
        if (null === $this->sources) {
            $byName = [];

            foreach ($this->registered as $source) {
                if (isset($byName[$source->name()])) {
                    throw InvalidTimeline::because(\sprintf('Two sources are named "%s".', $source->name()));
                }

                $byName[$source->name()] = $source;
            }

            $this->sources = $byName;
        }

        return $this->sources;
    }
}

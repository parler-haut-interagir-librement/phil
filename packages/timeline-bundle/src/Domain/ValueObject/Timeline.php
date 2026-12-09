<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Domain\ValueObject;

use Phil\TimelineBundle\Domain\Exception\InvalidTimeline;
use Phil\TimelineBundle\Domain\Rules;

/**
 * What a timeline is made of: its name, its title, the sources its entries come from, its threads in the order they
 * are shown, its eras, and the most entries it shows.
 */
final readonly class Timeline
{
    public const int DEFAULT_MAX_ENTRIES = 500;

    public const int MAX_ENTRIES = 10_000;

    private const string NAME_PATTERN = '/^[a-z][a-z0-9_-]{0,63}$/D';

    public string $title;

    /** @var list<Thread> */
    public array $threads;

    /** @var list<Era> */
    public array $eras;

    /** @var int<1, 10000> */
    public int $maxEntries;

    /**
     * @param list<string> $sources the names of the sources its entries come from, in order
     * @param list<Thread> $threads
     * @param list<Era>    $eras
     */
    public function __construct(
        public string $name,
        string $title,
        public array $sources,
        array $threads = [],
        array $eras = [],
        int $maxEntries = self::DEFAULT_MAX_ENTRIES,
    ) {
        if (1 !== preg_match(self::NAME_PATTERN, $name)) {
            throw InvalidTimeline::because('The name of a timeline is a lowercase letter, then up to 63 lowercase letters, digits, "_" or "-".');
        }

        $this->title = Rules::text($title, Rules::MAX_TITLE_LENGTH, 'the title of a timeline');

        if ([] === $sources || \count($sources) !== \count(array_unique($sources))) {
            throw InvalidTimeline::because(\sprintf('The timeline "%s" names at least one source, each once.', $name));
        }

        foreach ($sources as $source) {
            if (1 !== preg_match(self::NAME_PATTERN, $source)) {
                throw InvalidTimeline::because(\sprintf('The source "%s" of the timeline "%s" is not a name: a lowercase letter, then up to 63 lowercase letters, digits, "_" or "-".', $source, $name));
            }
        }

        if ($maxEntries < 1 || $maxEntries > self::MAX_ENTRIES) {
            throw InvalidTimeline::because(\sprintf('A timeline shows from 1 to %d entries.', self::MAX_ENTRIES));
        }

        $ids = array_map(static fn (Thread $thread): string => $thread->id, $threads);

        if (\count($ids) !== \count(array_unique($ids))) {
            throw InvalidTimeline::because(\sprintf('The timeline "%s" names each thread once.', $name));
        }

        foreach ($eras as $era) {
            if (null !== $era->thread && !\in_array($era->thread, $ids, true)) {
                throw InvalidTimeline::because(\sprintf('The era "%s" names the thread "%s", which the timeline "%s" does not have.', $era->id, $era->thread, $name));
            }
        }

        $eraIds = array_map(static fn (Era $era): string => $era->id, $eras);

        if (\count($eraIds) !== \count(array_unique($eraIds))) {
            throw InvalidTimeline::because(\sprintf('The timeline "%s" names each era once.', $name));
        }

        usort($eras, static fn (Era $a, Era $b): int => $a->start->compare($b->start));
        $this->threads = $threads;
        $this->eras = $eras;
        $this->maxEntries = $maxEntries;
    }

    public function thread(string $id): ?Thread
    {
        foreach ($this->threads as $thread) {
            if ($thread->id === $id) {
                return $thread;
            }
        }

        return null;
    }
}

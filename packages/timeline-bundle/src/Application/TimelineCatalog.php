<?php

declare(strict_types=1);

namespace Phil\TimelineBundle\Application;

use Phil\TimelineBundle\Domain\Exception\InvalidTimeline;
use Phil\TimelineBundle\Domain\Exception\TimelineNotFound;
use Phil\TimelineBundle\Domain\FuzzyDate;
use Phil\TimelineBundle\Domain\ValueObject\Era;
use Phil\TimelineBundle\Domain\ValueObject\Thread;
use Phil\TimelineBundle\Domain\ValueObject\Timeline;

/**
 * The timelines an application declares, by name.
 */
final readonly class TimelineCatalog
{
    /** @var array<string, Timeline> */
    private array $timelines;

    /**
     * @param iterable<Timeline> $timelines
     */
    public function __construct(iterable $timelines = [])
    {
        $byName = [];

        foreach ($timelines as $timeline) {
            if (isset($byName[$timeline->name])) {
                throw InvalidTimeline::because(\sprintf('Two timelines are named "%s".', $timeline->name));
            }

            $byName[$timeline->name] = $timeline;
        }

        $this->timelines = $byName;
    }

    /**
     * The catalog of the timelines written as the bundle's configuration `phil_timeline.timelines` writes them.
     *
     * @param array<array-key, array{title: string, sources: list<string>, max_entries: int, threads: array<array-key, string>, eras: list<array{id: string, title: string, start: string, end: ?string, thread: ?string}>}> $config
     *
     * @throws InvalidTimeline when a timeline, a thread, an era or a date breaks the rules of the package
     */
    public static function fromConfig(array $config): self
    {
        $timelines = [];

        foreach ($config as $name => $timeline) {
            $timelines[] = new Timeline(
                (string) $name,
                $timeline['title'],
                $timeline['sources'],
                array_map(
                    static fn (string|int $id): Thread => new Thread((string) $id, $timeline['threads'][$id]),
                    array_keys($timeline['threads']),
                ),
                array_map(static fn (array $era): Era => new Era(
                    $era['id'],
                    $era['title'],
                    FuzzyDate::parse($era['start']),
                    null === $era['end'] ? null : FuzzyDate::parse($era['end']),
                    $era['thread'],
                ), $timeline['eras']),
                $timeline['max_entries'],
            );
        }

        return new self($timelines);
    }

    /**
     * @throws TimelineNotFound when no timeline has that name
     */
    public function get(string $name): Timeline
    {
        return $this->timelines[$name] ?? throw TimelineNotFound::named($name);
    }

    public function has(string $name): bool
    {
        return isset($this->timelines[$name]);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->timelines);
    }
}

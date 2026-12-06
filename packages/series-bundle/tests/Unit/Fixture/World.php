<?php

declare(strict_types=1);

namespace Phil\SeriesBundle\Tests\Unit\Fixture;

use Phil\SeriesBundle\Application\ReaderPrivacy;
use Phil\SeriesBundle\Application\ReadingTracker;
use Phil\SeriesBundle\Application\SeriesCatalog;
use Phil\SeriesBundle\Application\SeriesEntries;
use Phil\SeriesBundle\Application\SeriesJsonLd;
use Phil\SeriesBundle\Application\SeriesNavigation;
use Phil\SeriesBundle\Application\SeriesSeasons;
use Phil\SeriesBundle\Domain\Contract\SeriesRepositoryInterface;
use Phil\SeriesBundle\Domain\ValueObject\Target;
use Symfony\Component\Clock\MockClock;

/**
 * The services of the bundle over one store, a clock that stands still and a recording dispatcher.
 */
final class World
{
    public MockClock $clock;

    public RecordingDispatcher $events;

    public SeriesCatalog $catalog;

    public SeriesSeasons $seasons;

    public SeriesEntries $entries;

    public SeriesNavigation $navigation;

    public ReadingTracker $reading;

    public ReaderPrivacy $privacy;

    public SeriesJsonLd $jsonLd;

    /**
     * @param list<string> $targetTypes
     */
    public function __construct(public SeriesRepositoryInterface $repository, array $targetTypes = [])
    {
        $this->clock = new MockClock('2026-12-03 10:00:00 UTC');
        $this->events = new RecordingDispatcher();
        $this->catalog = new SeriesCatalog($repository, $this->clock, $this->events);
        $this->seasons = new SeriesSeasons($repository, $this->clock);
        $this->entries = new SeriesEntries($repository, $this->clock, $this->events, $targetTypes);
        $this->navigation = new SeriesNavigation($repository, $this->clock);
        $this->reading = new ReadingTracker($repository, $this->clock, $this->events);
        $this->privacy = new ReaderPrivacy($repository);
        $this->jsonLd = new SeriesJsonLd($this->clock);
    }

    public static function lesson(string $id): Target
    {
        return new Target('lesson', $id);
    }

    /**
     * A series with an entry per identifier, lessons titled after them, and the events forgotten.
     *
     * @return array{string, list<string>} the series identifier, then the entry identifiers by place
     */
    public function series(string $title = 'Linear algebra', string ...$lessons): array
    {
        $series = $this->catalog->create($title);
        $ids = [];

        foreach ($lessons as $lesson) {
            $ids[] = $this->entries->add($series->id(), self::lesson($lesson), 'Lesson '.$lesson)->id();
        }

        $this->events->take();

        return [$series->id(), $ids];
    }
}

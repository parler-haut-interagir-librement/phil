<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Infrastructure\Reporting;

use DateTimeImmutable;
use DateTimeZone;
use Override;
use Phil\ReportingBundle\Application\Contract\SeriesSource;
use Phil\ReportingBundle\Domain\ValueObject\Period;
use Phil\ReportingBundle\Domain\ValueObject\Series;
use Phil\ReportingBundle\Domain\ValueObject\SeriesSet;
use Phil\SearchConsole\DateRange;
use Phil\SearchConsole\SearchType;
use Phil\SearchConsoleBundle\Domain\Contract\FigureStoreInterface;
use Phil\SearchConsoleBundle\Domain\Measure;

/**
 * The clicks and impressions of a copied property, day by day, for a chart widget of phil/reporting-bundle, read from
 * the store. A day not copied has no value; a period longer than a chart holds shows its latest days. The bundle
 * registers one per property, under the key `search_console.<property>`.
 */
final readonly class SearchConsoleSeries implements SeriesSource
{
    public function __construct(
        private FigureStoreInterface $store,
        private string $property,
        private SearchType $type,
    ) {
    }

    /**
     * The key of the class; each service registered by the bundle names its own in its tag.
     */
    #[Override]
    public static function key(): string
    {
        return 'search_console';
    }

    #[Override]
    public function title(): string
    {
        return 'Search Console';
    }

    #[Override]
    public function series(Period $period): SeriesSet
    {
        $range = SearchConsoleDays::of($period);
        $labels = [];
        $day = new DateTimeImmutable($range->end, new DateTimeZone('UTC'));

        while (\count($labels) < SeriesSet::MAX_LABELS && $range->includes($label = $day->format('Y-m-d'))) {
            array_unshift($labels, $label);
            $day = $day->modify('-1 day');
        }

        $byDay = [];

        foreach ($this->store->days($this->property, $this->type, DateRange::of($labels[0], $range->end)) as $figures) {
            $byDay[$figures->day] = $figures;
        }

        $clicks = [];
        $impressions = [];

        foreach ($labels as $label) {
            $clicks[] = isset($byDay[$label]) ? (float) $byDay[$label]->clicks : null;
            $impressions[] = isset($byDay[$label]) ? (float) $byDay[$label]->impressions : null;
        }

        return new SeriesSet($labels, [new Series(Measure::Clicks->title(), $clicks), new Series(Measure::Impressions->title(), $impressions)]);
    }
}

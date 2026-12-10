<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Infrastructure\Reporting;

use Override;
use Phil\ReportingBundle\Application\Contract\MetricSource;
use Phil\ReportingBundle\Domain\Format\MetricFormat;
use Phil\ReportingBundle\Domain\ValueObject\Metric;
use Phil\ReportingBundle\Domain\ValueObject\Period;
use Phil\SearchConsole\SearchType;
use Phil\SearchConsoleBundle\Domain\Contract\FigureStoreInterface;
use Phil\SearchConsoleBundle\Domain\Measure;
use Phil\SearchConsoleBundle\Domain\ValueObject\Totals;

/**
 * One figure of a copied property for a metric widget of phil/reporting-bundle — clicks, impressions, click rate or
 * average position over the days of the period —, read from the store, never from Google. The bundle registers one
 * per property and figure, under the key `search_console.<property>.<figure>`.
 */
final readonly class SearchConsoleMetric implements MetricSource
{
    public function __construct(
        private FigureStoreInterface $store,
        private string $property,
        private SearchType $type,
        private Measure $measure,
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
        return $this->measure->title();
    }

    #[Override]
    public function metric(Period $period): Metric
    {
        $value = $this->measure->of(Totals::of($this->store->days($this->property, $this->type, SearchConsoleDays::of($period))));

        return match ($this->measure) {
            Measure::Ctr => new Metric($value, MetricFormat::Percent, decimals: 1),
            Measure::Position => new Metric($value, decimals: 1),
            default => new Metric($value),
        };
    }
}

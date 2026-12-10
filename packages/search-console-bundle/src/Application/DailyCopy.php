<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Application;

use DateTimeImmutable;
use DateTimeZone;
use Phil\SearchConsole\DataState;
use Phil\SearchConsole\DateRange;
use Phil\SearchConsole\Dimension;
use Phil\SearchConsole\Exception\SearchConsoleException;
use Phil\SearchConsole\SearchAnalyticsQuery;
use Phil\SearchConsole\SearchAnalyticsReport;
use Phil\SearchConsole\SearchType;
use Phil\SearchConsoleBundle\Domain\Contract\FigureStoreInterface;
use Phil\SearchConsoleBundle\Domain\Exception\UnknownProperty;
use Phil\SearchConsoleBundle\Domain\ValueObject\DayFigures;
use Phil\SearchConsoleBundle\Domain\ValueObject\PropertySettings;
use Psr\Clock\ClockInterface;

/**
 * Copies the figures of a property into the store, since Google keeps sixteen months of them: for each type of search,
 * the days from the one after the latest final day held — or the days of the first copy — to yesterday, with the latest
 * days, provisional, among them.
 *
 * Each day is written whole, its totals and its detailed rows together, over what the store held of it: a provisional
 * day is replaced at the next copy, a final day is never read again. A day without impressions is kept with zeros.
 * The totals come from a report grouped by day only, so that they count the rare queries Google leaves out of the
 * detailed rows. The detailed rows of the range come most clicked first, cut at the property's limit.
 */
final readonly class DailyCopy
{
    public function __construct(
        private Properties $properties,
        private FigureStoreInterface $store,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @throws UnknownProperty
     * @throws SearchConsoleException when Google refuses or does not answer: the days written before stay
     */
    public function copy(string $name): CopyReport
    {
        $settings = $this->properties->settings($name);
        $now = $this->clock->now();
        $copies = [];

        foreach ($settings->types as $type) {
            $copies[] = $this->copyType($settings, $type, $now);
        }

        return new CopyReport($name, $copies);
    }

    private function copyType(PropertySettings $settings, SearchType $type, DateTimeImmutable $now): TypeCopy
    {
        $initial = $settings->initialRange($now);
        $last = $this->store->lastFinalDay($settings->name, $type);
        $start = null === $last ? $initial->start : max($this->next($last), $initial->start);

        if ($start > $initial->end) {
            return new TypeCopy($type, null, 0, 0, $last, false);
        }

        $range = DateRange::of($start, $initial->end);
        $client = $this->properties->client($settings->name);
        $report = $client->searchAnalytics($settings->property, new SearchAnalyticsQuery($range, [Dimension::Date], $type, dataState: DataState::All, rowLimit: SearchAnalyticsQuery::MAX_ROWS));
        $totals = [];

        foreach ($report->rows as $row) {
            $totals[$row->keys[Dimension::Date->value]] = $row;
        }

        $rows = [];
        $read = 0;

        if ([] !== $settings->dimensions) {
            $query = new SearchAnalyticsQuery($range, [Dimension::Date, ...$settings->dimensions], $type, dataState: DataState::All, rowLimit: min(SearchAnalyticsQuery::MAX_ROWS, $settings->maxRows));

            foreach ($client->rows($settings->property, $query, $settings->maxRows) as $row) {
                $rows[$row->keys[Dimension::Date->value]][] = $row;
                ++$read;
            }
        }

        $provisionalFrom = $this->provisionalFrom($report);
        $days = 0;
        $written = 0;

        for ($day = $range->start; $day <= $range->end; $day = $this->next($day)) {
            $provisional = null !== $provisionalFrom && $day >= $provisionalFrom;
            $figures = isset($totals[$day]) ? DayFigures::of($day, $totals[$day], $provisional) : DayFigures::empty($day, $provisional);
            $dayRows = $rows[$day] ?? [];
            $this->store->replaceDay($settings->name, $type, $figures, $dayRows);
            ++$days;
            $written += \count($dayRows);

            // The range starts after the latest final day held: a final day read is the latest one.
            if (!$figures->provisional) {
                $last = $day;
            }
        }

        return new TypeCopy($type, $range, $days, $written, $last, $read >= $settings->maxRows);
    }

    /**
     * The first day of the report whose figures may still change, in Search Console's days.
     */
    private function provisionalFrom(SearchAnalyticsReport $report): ?string
    {
        return $report->firstIncompleteDate ?? $report->firstIncompleteHour?->setTimezone(new DateTimeZone(DateRange::TIME_ZONE))->format('Y-m-d');
    }

    private function next(string $day): string
    {
        return new DateTimeImmutable($day, new DateTimeZone('UTC'))->modify('+1 day')->format('Y-m-d');
    }
}

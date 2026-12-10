<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Infrastructure\Memory;

use Override;
use Phil\SearchConsole\DateRange;
use Phil\SearchConsole\Row;
use Phil\SearchConsole\SearchType;
use Phil\SearchConsoleBundle\Domain\Contract\FigureStoreInterface;
use Phil\SearchConsoleBundle\Domain\ValueObject\DayFigures;

/**
 * The figures in memory, lost at the end of the process: for tests, and for trying the bundle out.
 */
final class InMemoryFigureStore implements FigureStoreInterface
{
    /** @var array<string, array<string, array<string, array{DayFigures, list<Row>}>>> by property, type and day */
    private array $days = [];

    #[Override]
    public function replaceDay(string $property, SearchType $type, DayFigures $totals, array $rows): void
    {
        usort($rows, static fn (Row $a, Row $b): int => [$b->clicks, $b->impressions] <=> [$a->clicks, $a->impressions]);
        $this->days[$property][$type->value][$totals->day] = [$totals, $rows];
    }

    #[Override]
    public function lastFinalDay(string $property, SearchType $type): ?string
    {
        $final = array_keys(array_filter($this->days[$property][$type->value] ?? [], static fn (array $day): bool => !$day[0]->provisional));

        return [] === $final ? null : max($final);
    }

    #[Override]
    public function days(string $property, SearchType $type, DateRange $range): array
    {
        $days = [];

        foreach ($this->days[$property][$type->value] ?? [] as $day => [$totals]) {
            if ($range->includes($day)) {
                $days[$day] = $totals;
            }
        }

        ksort($days, \SORT_STRING);

        return array_values($days);
    }

    #[Override]
    public function rows(string $property, SearchType $type, string $day): array
    {
        return $this->days[$property][$type->value][$day][1] ?? [];
    }

    #[Override]
    public function forget(string $property): void
    {
        unset($this->days[$property]);
    }

    /**
     * Forgets everything: between two requests of a worker, under the tag `kernel.reset`.
     */
    public function reset(): void
    {
        $this->days = [];
    }
}

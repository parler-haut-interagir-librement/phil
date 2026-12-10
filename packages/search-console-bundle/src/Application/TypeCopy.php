<?php

declare(strict_types=1);

namespace Phil\SearchConsoleBundle\Application;

use Phil\SearchConsole\DateRange;
use Phil\SearchConsole\SearchType;

/**
 * What one copy did for one type of search: the days it read, or none when every day up to yesterday was final
 * already, the days and detailed rows it wrote, the latest final day held now, and whether the detailed rows were cut
 * at the limit.
 */
final readonly class TypeCopy
{
    public function __construct(
        public SearchType $type,
        public ?DateRange $range,
        public int $days,
        public int $rows,
        public ?string $lastFinalDay,
        public bool $truncated,
    ) {
    }
}

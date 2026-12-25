<?php

declare(strict_types=1);

namespace Phil\ImportWizard\Tests\Unit\Import;

use Phil\ImportWizard\Import\Importer;
use Phil\ImportWizard\Lms\LmsProfiles;
use Phil\ImportWizard\Plan\ImportPlan;
use Phil\ImportWizard\Plan\NaturalKey;
use Phil\ImportWizard\Plan\PlannedRow;
use Phil\ImportWizard\Plan\RowAction;
use Phil\ImportWizard\Profile\ColumnMapping;
use Phil\ImportWizard\Tests\Support\MemoryTarget;
use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\TestCase;

/**
 * A mutant these tests would kill makes an import slower, not wrong: they attribute no coverage. Two sizes are compared
 * rather than held to a number of seconds: four times as many rows take about four times as long, sixteen times when
 * each row is compared with the whole batch.
 */
#[CoversNothing]
final class ImporterLinearityTest extends TestCase
{
    /** Under a quadratic import's 16, well over a linear one's 4. */
    private const float MAXIMUM_RATIO = 10.0;

    /** The time under which an import counts as this floor, in seconds. */
    private const float FLOOR = 0.002;

    public function testTheTimeGrowsWithTheRowsOfABatchNotWithTheirSquare(): void
    {
        [$small, $large] = [$this->plan(2_000), $this->plan(8_000)];
        [$before, $after] = [\INF, \INF];

        for ($reading = 0; $reading < 3; ++$reading) {
            $before = min($before, $this->time($small));
            $after = min($after, $this->time($large));
        }

        self::assertLessThan(self::MAXIMUM_RATIO, $after / max($before, self::FLOOR));
    }

    private function plan(int $rows): ImportPlan
    {
        // Each row refers to a line of the file outside the batch, so nothing is written before the end.
        $planned = array_map(static fn (int $line): PlannedRow => new PlannedRow($line, RowAction::Create, new NaturalKey([(string) $line]), [], ['Parent' => 1_000_000], []), range(2, $rows + 1));

        return new ImportPlan(LmsProfiles::organisationalUnits(), [], new ColumnMapping([]), $planned, []);
    }

    private function time(ImportPlan $plan): float
    {
        $start = $this->processorTime();
        new Importer(100_000)->commit($plan, new MemoryTarget('organisational-unit'));

        return $this->processorTime() - $start;
    }

    private function processorTime(): float
    {
        /** @var array<string, int> $usage */
        $usage = getrusage();

        return $usage['ru_utime.tv_sec'] + $usage['ru_utime.tv_usec'] / 1_000_000;
    }
}

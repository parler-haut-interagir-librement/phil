<?php

declare(strict_types=1);

namespace Phil\Automations\Tests\Unit\Run;

use Phil\Automations\Contract\StepCounts;
use Phil\Automations\Definition\AutomationId;
use Phil\Automations\Run\StepCount;
use Phil\Automations\Run\StepOutcome;
use PHPUnit\Framework\TestCase;

/**
 * What every store of counts promises.
 */
abstract class StepCountsTestCase extends TestCase
{
    abstract protected function counts(): StepCounts;

    public function testEachOutcomeIsCountedByStep(): void
    {
        $counts = $this->counts();
        $id = AutomationId::fromString('welcome');

        self::assertSame([], $counts->of($id, 1));

        $counts->add($id, 1, 'one', StepOutcome::Passed);
        $counts->add($id, 1, 'one', StepOutcome::Passed);
        $counts->add($id, 1, 'one', StepOutcome::Failed);
        $counts->add($id, 1, 'two', StepOutcome::Filtered);

        self::assertEquals([new StepCount('one', 2, 0, 1), new StepCount('two', 0, 1, 0)], self::sorted($counts->of($id, 1)));
    }

    public function testVersionsAndAutomationsAreCountedApart(): void
    {
        $counts = $this->counts();
        $id = AutomationId::fromString('welcome');
        $other = AutomationId::fromString('goodbye');

        $counts->add($id, 1, 'one', StepOutcome::Passed);
        $counts->add($id, 2, 'one', StepOutcome::Failed);
        $counts->add($other, 1, 'one', StepOutcome::Filtered);

        self::assertEquals([new StepCount('one', 1)], $counts->of($id, 1));
        self::assertEquals([new StepCount('one', failed: 1)], $counts->of($id, 2));
        self::assertEquals([new StepCount('one', filtered: 1)], $counts->of($other, 1));
        self::assertSame([], $counts->of($other, 2));
    }

    /**
     * @param list<StepCount> $counts
     *
     * @return list<StepCount>
     */
    protected static function sorted(array $counts): array
    {
        usort($counts, static fn (StepCount $a, StepCount $b): int => $a->stepId <=> $b->stepId);

        return $counts;
    }
}

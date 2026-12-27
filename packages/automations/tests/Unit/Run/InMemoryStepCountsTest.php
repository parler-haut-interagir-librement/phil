<?php

declare(strict_types=1);

namespace Phil\Automations\Tests\Unit\Run;

use Override;
use Phil\Automations\Contract\StepCounts;
use Phil\Automations\Run\InMemoryStepCounts;
use Phil\Automations\Run\StepCount;
use Phil\Automations\Run\StepOutcome;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryStepCounts::class)]
#[CoversClass(StepCount::class)]
#[CoversClass(StepOutcome::class)]
final class InMemoryStepCountsTest extends StepCountsTestCase
{
    public function testTheTotalOfAStep(): void
    {
        self::assertSame(9, new StepCount('one', 5, 3, 1)->total());
    }

    #[Override]
    protected function counts(): StepCounts
    {
        return new InMemoryStepCounts();
    }
}

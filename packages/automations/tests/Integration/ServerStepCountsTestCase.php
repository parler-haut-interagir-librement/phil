<?php

declare(strict_types=1);

namespace Phil\Automations\Tests\Integration;

use Doctrine\DBAL\Connection;
use Override;
use Phil\Automations\Contract\StepCounts;
use Phil\Automations\Dbal\DbalStepCounts;
use Phil\Automations\Definition\AutomationId;
use Phil\Automations\Run\StepCount;
use Phil\Automations\Run\StepOutcome;
use Phil\Automations\Tests\Unit\Run\StepCountsTestCase;

/**
 * Every promise of the counts on a real server, and two connections that count the same step.
 */
abstract class ServerStepCountsTestCase extends StepCountsTestCase
{
    private const string TABLE = 'phil_automation_step_count_test';

    private ?Connection $connection = null;

    abstract protected function variable(): string;

    #[Override]
    protected function tearDown(): void
    {
        $this->connection?->close();
    }

    public function testTwoConnectionsCountTheSameStepWithoutLosingARun(): void
    {
        $counts = $this->counts();
        $connection = Server::connect($this->variable());
        $other = new DbalStepCounts($connection, self::TABLE);
        $id = AutomationId::fromString('welcome');

        for ($i = 0; $i < 5; ++$i) {
            $other->add($id, 1, 'one', StepOutcome::Passed);
            $counts->add($id, 1, 'one', StepOutcome::Passed);
        }

        $connection->close();

        self::assertEquals([new StepCount('one', 10)], $counts->of($id, 1));
    }

    #[Override]
    protected function counts(): StepCounts
    {
        $connection = $this->connection ??= Server::connect($this->variable());
        $store = new DbalStepCounts($connection, self::TABLE);
        Server::reset($connection, self::TABLE, $store->configureSchema(...));

        return $store;
    }
}

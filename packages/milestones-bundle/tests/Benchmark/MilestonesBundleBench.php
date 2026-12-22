<?php

declare(strict_types=1);

namespace Phil\MilestonesBundle\Tests\Benchmark;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Iterations;
use Phil\Bench\Attribute\Revs;
use Phil\Milestones\Milestone;
use Phil\MilestonesBundle\Application\ConfiguredGoalCatalog;
use Phil\MilestonesBundle\Application\Milestones;
use Phil\MilestonesBundle\Infrastructure\Doctrine\DoctrineGoalStateRepository;
use Symfony\Component\Clock\MockClock;

/**
 * The paths a site takes on each event and each page: a count toward a goal of 200 milestones under its lock on
 * SQLite, and where the goal stands.
 */
#[Groups('milestones-bundle')]
final readonly class MilestonesBundleBench
{
    private Milestones $milestones;

    public function __construct()
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__, 2).'/src/Domain/Model'], true);
        $configuration->enableNativeLazyObjects(true);

        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $entityManager = new EntityManager($connection, $configuration);
        new SchemaTool($entityManager)->createSchema($entityManager->getMetadataFactory()->getAllMetadata());
        $clock = new MockClock('2026-12-01 15:00:00 UTC');

        $milestones = [];

        for ($i = 1; $i <= 200; ++$i) {
            $milestones[] = ['id' => 'm'.$i, 'threshold' => $i * 1_000, 'unlock' => 'automatic', 'visibility' => 'published', 'reward_term' => 'kept', 'label' => null];
        }

        $catalog = new ConfiguredGoalCatalog(['pledges' => ['counter' => 'amount', 'start' => null, 'timezone' => 'UTC', 'milestones' => $milestones]]);
        $this->milestones = new Milestones($catalog, new DoctrineGoalStateRepository($connection, $clock), $clock);
        $this->milestones->set('pledges', 100_000);
    }

    #[Revs(500)]
    #[Iterations(5)]
    public function benchCountTowardAGoal(): void
    {
        $this->milestones->add('pledges', 7);
    }

    #[Revs(1000)]
    #[Iterations(5)]
    public function benchReadWhereAGoalStands(): ?Milestone
    {
        return $this->milestones->progress('pledges')->next();
    }
}

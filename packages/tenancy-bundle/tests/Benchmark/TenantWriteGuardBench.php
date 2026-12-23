<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Benchmark;

use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\Event\OnFlushEventArgs;
use Doctrine\ORM\ORMSetup;
use Generator;
use LogicException;
use Phil\Bench\Attribute\BeforeMethods;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\ParamProviders;
use Phil\Bench\Attribute\Revs;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Doctrine\ActiveTenantFilter;
use Phil\TenancyBundle\Infrastructure\Doctrine\TenantWriteGuard;
use Phil\TenancyBundle\Tests\Functional\App\Entity\Invoice;

/**
 * The guard looks at every entity a flush writes, and reads the attribute of its class each time. The entities are
 * scheduled, and nothing is written: the time is the guard's alone, on top of what Doctrine takes to write them.
 */
#[BeforeMethods('setUp')]
#[Revs(50)]
#[Groups('tenancy', 'doctrine')]
final class TenantWriteGuardBench
{
    private readonly TenantWriteGuard $guard;

    private ?EntityManager $manager = null;

    public function __construct()
    {
        $this->guard = new TenantWriteGuard();
    }

    /**
     * @param array{entities: int} $params
     */
    public function setUp(array $params): void
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__).'/Functional/App/Entity'], true);
        $configuration->enableNativeLazyObjects(true);
        $configuration->addFilter(ActiveTenantFilter::NAME, ActiveTenantFilter::class);

        $manager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $configuration), $configuration);
        $filter = $manager->getFilters()->enable(ActiveTenantFilter::NAME);

        if (!$filter instanceof ActiveTenantFilter) {
            throw new LogicException('Another filter has the name of the tenant filter.');
        }

        $filter->activate(TenantId::fromString('retail'));

        for ($i = 0; $i < $params['entities']; ++$i) {
            $manager->persist(new Invoice('retail', 'Invoice '.$i));
        }

        $this->manager = $manager;
    }

    #[ParamProviders('flushes')]
    public function benchFlush(): void
    {
        $this->guard->onFlush(new OnFlushEventArgs($this->manager ?? throw new LogicException('setUp() was not called.')));
    }

    /**
     * @return Generator<string, array{entities: int}>
     */
    public static function flushes(): Generator
    {
        yield '1 entity' => ['entities' => 1];
        yield '1 000 entities' => ['entities' => 1000];
    }
}

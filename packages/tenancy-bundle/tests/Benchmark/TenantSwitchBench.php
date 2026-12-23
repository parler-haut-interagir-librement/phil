<?php

declare(strict_types=1);

namespace Phil\TenancyBundle\Tests\Benchmark;

use ArrayObject;
use Doctrine\DBAL\DriverManager;
use Doctrine\ORM\EntityManager;
use Doctrine\ORM\ORMSetup;
use Doctrine\ORM\Tools\SchemaTool;
use LogicException;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Revs;
use Phil\Bench\Attribute\WorkerMode;
use Phil\TenancyBundle\Application\Contract\TenantActivation;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyBundle\Infrastructure\Cache\TenantScopedPool;
use Phil\TenancyBundle\Infrastructure\Cache\TenantScopedTagAwarePool;
use Phil\TenancyBundle\Infrastructure\Doctrine\ActiveTenantFilter;
use Phil\TenancyBundle\Infrastructure\Doctrine\DoctrineTenantActivation;
use Phil\TenancyBundle\Tests\Benchmark\Fixture\Registry;
use Phil\TenancyBundle\Tests\Functional\App\Entity\Invoice;
use Symfony\Component\Cache\Adapter\ArrayAdapter;
use Symfony\Component\Cache\Adapter\TagAwareAdapter;

/**
 * One worker serving two tenants in turn, the Doctrine filter and two cache pools following the tenant: what a request
 * pays to enter its tenant and leave it, alone, then around a query of fifty entities and two reads of the cache. A row
 * or an entry of the other tenant stops the benchmark.
 */
#[Revs(200)]
#[WorkerMode(tenants: ['retail', 'wholesale'])]
#[Groups('tenancy', 'doctrine')]
final readonly class TenantSwitchBench
{
    private const int INVOICES = 50;

    private EntityManager $manager;

    private TenantScopedPool $pool;

    private TenantScopedTagAwarePool $tagAware;

    private TenantContext $tenants;

    public function __construct()
    {
        $configuration = ORMSetup::createAttributeMetadataConfig([\dirname(__DIR__).'/Functional/App/Entity'], true);
        $configuration->enableNativeLazyObjects(true);
        $configuration->addFilter(ActiveTenantFilter::NAME, ActiveTenantFilter::class);

        $this->manager = new EntityManager(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true], $configuration), $configuration);
        $this->manager->getFilters()->enable(ActiveTenantFilter::NAME);
        new SchemaTool($this->manager)->createSchema([$this->manager->getClassMetadata(Invoice::class)]);

        foreach (['retail', 'wholesale'] as $tenant) {
            for ($i = 0; $i < self::INVOICES; ++$i) {
                $this->manager->persist(new Invoice($tenant, 'Invoice '.$i));
            }
        }

        $this->manager->flush();
        $this->manager->clear();

        // The pools are among the activations of the context they read.
        /** @var ArrayObject<int, TenantActivation> $activations */
        $activations = new ArrayObject();
        $this->tenants = new TenantContext($activations);
        $this->pool = new TenantScopedPool(new ArrayAdapter(), $this->tenants);
        $this->tagAware = new TenantScopedTagAwarePool(new TagAwareAdapter($this->pool), $this->tenants);
        $activations->append(new DoctrineTenantActivation(new Registry($this->manager)));
        $activations->append($this->pool);
        $activations->append($this->tagAware);
    }

    /**
     * @param array<string, mixed> $params
     */
    public function benchEnterAndLeave(array $params, string $tenant): void
    {
        $this->tenants->enter(TenantId::fromString($tenant));
        $this->tenants->leave();
    }

    /**
     * @param array<string, mixed> $params
     */
    public function benchRequest(array $params, string $tenant): void
    {
        $this->tenants->enter(TenantId::fromString($tenant));

        $invoices = $this->manager->getRepository(Invoice::class)->findAll();

        foreach ($invoices as $invoice) {
            if ($invoice->tenantRef !== $tenant) {
                throw new LogicException('An invoice of the other tenant was read.');
            }
        }

        $callback = static fn (): string => $tenant;

        if (self::INVOICES !== \count($invoices) || $tenant !== $this->pool->get('name', $callback) || $tenant !== $this->tagAware->get('tagged', $callback)) {
            throw new LogicException('The data of the tenant is not what was read.');
        }

        $this->tenants->leave();
    }
}

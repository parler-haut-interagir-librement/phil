<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Benchmark;

use Doctrine\DBAL\Configuration;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Logging\Middleware;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\Bench\Attribute\Groups;
use Phil\Bench\Attribute\Revs;
use Phil\Bench\Attribute\WorkerMode;
use Phil\Bench\Contract\CountsQueries;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyDatabaseBundle\Infrastructure\Availability\DbalTenantDatabaseAvailability;
use Phil\TenancyDatabaseBundle\Infrastructure\Availability\TenantAvailabilityGuard;
use Phil\TenancyDatabaseBundle\Infrastructure\Doctrine\StoreTables;
use Phil\TenancyDatabaseBundle\Infrastructure\Http\RefuseUnavailableTenant;
use Phil\TenancyDatabaseBundle\Infrastructure\Placement\DbalPlacementStore;
use Phil\TenancyDatabaseBundle\Tests\Benchmark\Fixture\QueryCounter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

/**
 * A request whose host serves a tenant passes the listener twice, before the firewall and once the account's tenant is
 * resolved, with the placements and the suspensions in the tables of the shared database. SQLite in memory answers: on a
 * server, each query is a round trip more, so the queries matter more than the time.
 */
#[Revs(200)]
#[WorkerMode(tenants: ['retail', 'wholesale'])]
#[Groups('tenancy', 'doctrine')]
final readonly class RefuseUnavailableTenantBench implements CountsQueries
{
    private QueryCounter $counter;

    private TenantContext $tenants;

    private RefuseUnavailableTenant $listener;

    private HttpKernelInterface $kernel;

    public function __construct()
    {
        $this->counter = new QueryCounter();
        $connection = DriverManager::getConnection(
            ['driver' => 'pdo_sqlite', 'memory' => true],
            new Configuration()->setMiddlewares([new Middleware($this->counter)]),
        );
        $connection->createSchemaManager()->createSchemaObjects(StoreTables::configure(Schema::editor()->create()));

        $this->tenants = new TenantContext();
        $this->listener = new RefuseUnavailableTenant(
            $this->tenants,
            new TenantAvailabilityGuard(new DbalPlacementStore($connection), new DbalTenantDatabaseAvailability($connection)),
            60,
        );
        $this->kernel = new class implements HttpKernelInterface {
            #[Override]
            public function handle(Request $request, int $type = self::MAIN_REQUEST, bool $catch = true): Response
            {
                return new Response();
            }
        };
    }

    /**
     * @param array<string, mixed> $params
     */
    public function benchRequestOfAHostTenant(array $params, string $tenant): void
    {
        $this->tenants->enter(TenantId::fromString($tenant));
        $event = new RequestEvent($this->kernel, new Request(), HttpKernelInterface::MAIN_REQUEST);
        $this->listener->onRequest($event);
        $this->listener->onRequest($event);

        $this->tenants->leave();
    }

    #[Override]
    public function queryCount(): int
    {
        return $this->counter->queries;
    }
}

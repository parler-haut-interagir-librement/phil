<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Unit\Infrastructure\Move;

use Doctrine\DBAL\DriverManager;
use Override;
use Phil\TenancyBundle\Application\Contract\TenantPlacement;
use Phil\TenancyBundle\Application\TenantContext;
use Phil\TenancyBundle\Domain\Placement\Placement;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyDatabaseBundle\Domain\Exception\TenantNotMoved;
use Phil\TenancyDatabaseBundle\Domain\Exception\TenantNotPurged;
use Phil\TenancyDatabaseBundle\Infrastructure\Doctrine\TenantDatabaseRouter;
use Phil\TenancyDatabaseBundle\Infrastructure\Move\MoveLocks;
use Phil\TenancyDatabaseBundle\Infrastructure\Move\MoveReport;
use Phil\TenancyDatabaseBundle\Infrastructure\Move\TenantMover;
use Phil\TenancyDatabaseBundle\Infrastructure\Placement\ConfiguredPlacements;
use Phil\TenancyDatabaseBundle\Tests\Unit\Fixture\MemoryAvailability;
use Phil\TenancyDatabaseBundle\Tests\Unit\Fixture\RecordingLogger;
use Phil\TenancyDatabaseBundle\Tests\Unit\Fixture\Sqlite;
use Phil\TenancyDatabaseBundle\Tests\Unit\Fixture\StoredPlacements;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use Psr\Log\LogLevel;
use ReflectionMethod;
use RuntimeException;
use Symfony\Component\Lock\Exception\LockReleasingException;
use Symfony\Component\Lock\PersistingStoreInterface;
use Symfony\Component\Lock\Store\InMemoryStore;

#[CoversClass(TenantMover::class)]
#[CoversClass(MoveReport::class)]
final class TenantMoverTest extends TestCase
{
    private InMemoryStore $store;

    #[Override]
    protected function setUp(): void
    {
        $this->store = new InMemoryStore();
    }

    public function testAReadOnlyPlacementCannotMoveATenant(): void
    {
        $this->expectException(TenantNotMoved::class);
        $this->expectExceptionMessageIsOrContains('The tenant "retail" cannot be moved: the TenantPlacement service does not implement PlacementStore.');

        $this->mover(new ConfiguredPlacements())->move(TenantId::fromString('retail'), Placement::dedicated('tenant_retail'));
    }

    public function testATenantAlreadyInTheTargetIsNotMoved(): void
    {
        $availability = new MemoryAvailability();
        $report = $this->mover(new StoredPlacements(['wholesale' => 'tenant_wholesale']), $availability)->move(TenantId::fromString('wholesale'), Placement::dedicated('tenant_wholesale'));

        self::assertFalse($report->moved());
        self::assertSame([], $report->rows);
        self::assertFalse($report->sourcePurged);
        self::assertSame('wholesale', $report->tenant->value);
        self::assertSame([], $availability->tenants, 'The tenant was never suspended.');
        self::assertFalse($report->resumed);
        self::assertSame([], $report->leftovers);
    }

    public function testATenantLeftSuspendedInTheTargetIsResumed(): void
    {
        $availability = new MemoryAvailability();
        $wholesale = TenantId::fromString('wholesale');
        $availability->suspendTenant($wholesale);

        $report = $this->mover(new StoredPlacements(['wholesale' => 'tenant_wholesale']), $availability)->move($wholesale, Placement::dedicated('tenant_wholesale'));

        self::assertFalse($report->moved());
        self::assertTrue($report->resumed);
        self::assertSame([], $availability->tenants);
    }

    public function testATenantMovesOnceAtATime(): void
    {
        $retail = TenantId::fromString('retail');
        $mover = $this->mover(new StoredPlacements());
        $lock = $this->locks()->of($retail);
        self::assertTrue($lock->acquire());

        try {
            $mover->move($retail, Placement::shared());
            self::fail('The second move was not refused.');
        } catch (TenantNotMoved $tenantNotMoved) {
            self::assertSame('The tenant "retail" is being moved already, by another process.', $tenantNotMoved->getMessage());
        }

        self::assertFalse($mover->move(TenantId::fromString('outlet'), Placement::shared())->moved(), 'Another tenant is not held.');
        $lock->release();
        self::assertFalse($mover->move($retail, Placement::shared())->moved());
        self::assertFalse($mover->move($retail, Placement::shared())->moved(), 'Each move releases its lock.');
    }

    public function testALockThatCannotBeReleasedIsLogged(): void
    {
        $store = self::createStub(PersistingStoreInterface::class);
        $store->method('exists')->willReturn(true);
        $store->method('delete')->willThrowException(new RuntimeException('Gone away.'));
        $logger = new RecordingLogger();

        self::assertFalse($this->mover(new StoredPlacements(), store: $store, logger: $logger)->move(TenantId::fromString('retail'), Placement::shared())->moved());
        self::assertSame([[LogLevel::WARNING, 'The lock of the move of the tenant "{tenant}" could not be released: {failure}.', ['tenant' => 'retail', 'failure' => LockReleasingException::class]]], $logger->records);
        self::assertFalse($this->mover(new StoredPlacements(), store: $store)->move(TenantId::fromString('retail'), Placement::shared())->moved());
    }

    public function testOnlyTheRowsOfAFormerDatabaseArePurged(): void
    {
        $wholesale = TenantId::fromString('wholesale');
        $mover = $this->mover(new StoredPlacements(['wholesale' => 'tenant_wholesale']));
        $refusals = [];

        foreach ([[Placement::shared(), Placement::dedicated('tenant_old')], [Placement::dedicated('tenant_wholesale'), Placement::dedicated('tenant_wholesale')]] as [$current, $former]) {
            try {
                $mover->purge($wholesale, $current, $former, static fn (): bool => true);
            } catch (TenantNotPurged $refusal) {
                $refusals[] = $refusal->getMessage();
            }
        }

        self::assertSame([
            'The tenant "wholesale" lives in "tenant_wholesale", not in "shared": nothing was deleted.',
            'The tenant "wholesale" lives in "tenant_wholesale": its rows there are not those of a former database.',
        ], $refusals);
    }

    public function testAReadOnlyPlacementHasNoFormerDatabase(): void
    {
        $this->expectException(TenantNotMoved::class);

        $this->mover(new ConfiguredPlacements())->purge(TenantId::fromString('retail'), Placement::shared(), Placement::dedicated('tenant_old'), static fn (): bool => true);
    }

    public function testTheRowsLeftInTheSourceAreRemovedUnlessTheCallerKeepsThem(): void
    {
        $parameters = new ReflectionMethod(TenantMover::class, 'move')->getParameters();

        self::assertSame('keepSource', $parameters[2]->getName());
        self::assertFalse($parameters[2]->getDefaultValue());
    }

    public function testAReportOfAMove(): void
    {
        $report = new MoveReport(TenantId::fromString('retail'), Placement::shared(), Placement::dedicated('tenant_retail'), ['invoice' => 2], true);

        self::assertTrue($report->moved());
        self::assertFalse($report->resumed);
    }

    private function mover(TenantPlacement $placement, ?MemoryAvailability $availability = null, ?PersistingStoreInterface $store = null, ?LoggerInterface $logger = null): TenantMover
    {
        $entityManager = Sqlite::entityManager(\dirname(__DIR__, 2).'/Fixture/Plan');

        return new TenantMover($entityManager->getConnection(), new TenantDatabaseRouter(), $entityManager, $placement, $availability ?? new MemoryAvailability(), new TenantContext(), $this->locks($store), 0, $logger);
    }

    private function locks(?PersistingStoreInterface $store = null): MoveLocks
    {
        return new MoveLocks(DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]), new TenantDatabaseRouter(), $store ?? $this->store);
    }
}

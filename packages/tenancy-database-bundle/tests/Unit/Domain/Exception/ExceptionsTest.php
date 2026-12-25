<?php

declare(strict_types=1);

namespace Phil\TenancyDatabaseBundle\Tests\Unit\Domain\Exception;

use Phil\Ddd\Exception\DomainError;
use Phil\TenancyBundle\Domain\Placement\Placement;
use Phil\TenancyBundle\Domain\ValueObject\TenantId;
use Phil\TenancyDatabaseBundle\Domain\Exception\QueueFollowsTenant;
use Phil\TenancyDatabaseBundle\Domain\Exception\TenantDatabaseUnavailable;
use Phil\TenancyDatabaseBundle\Domain\Exception\TenantNotCopyable;
use Phil\TenancyDatabaseBundle\Domain\Exception\TenantNotMoved;
use Phil\TenancyDatabaseBundle\Domain\Exception\TenantNotPurged;
use Phil\TenancyDatabaseBundle\Domain\Exception\TenantSwitchInTransaction;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use RuntimeException;

#[CoversClass(QueueFollowsTenant::class)]
#[CoversClass(TenantDatabaseUnavailable::class)]
#[CoversClass(TenantNotCopyable::class)]
#[CoversClass(TenantNotMoved::class)]
#[CoversClass(TenantNotPurged::class)]
#[CoversClass(TenantSwitchInTransaction::class)]
final class ExceptionsTest extends TestCase
{
    public function testTheMessagesNameTheTenantAndTheDatabases(): void
    {
        $tenant = TenantId::fromString('retail');
        $dedicated = Placement::dedicated('tenant_retail');

        self::assertSame('The tenant "retail" is being moved to another database.', TenantDatabaseUnavailable::suspendedTenant($tenant)->getMessage());
        self::assertSame('The database "tenant_retail" of the tenant "retail" failed its last migration.', TenantDatabaseUnavailable::suspendedDatabase($tenant, $dedicated)->getMessage());
        self::assertSame('The tenant "retail" lives in the database "tenant_retail", but a transaction is open in "shared": commit or roll it back before entering the tenant.', TenantSwitchInTransaction::between(Placement::shared(), $dedicated, $tenant)->getMessage());
        self::assertSame('The tenant "retail" cannot be moved: the TenantPlacement service does not implement PlacementStore.', TenantNotMoved::placementIsReadOnly($tenant)->getMessage());
        self::assertSame('The tenant "retail" was not moved to "tenant_retail": the rows of invoice in the target differ from those of the source.', TenantNotMoved::verificationFailed($tenant, $dedicated, 'invoice')->getMessage());
        self::assertSame('The tenant "retail" cannot be moved: the server has none of the locks that keep two moves of a tenant apart, which MySQL, MariaDB and PostgreSQL have.', TenantNotMoved::noLock($tenant)->getMessage());
        self::assertSame('The tenant "retail" is being moved already, by another process.', TenantNotMoved::alreadyMoving($tenant)->getMessage());
        self::assertSame('The tenant "retail" was not moved to "tenant_retail": the lock of the move was lost with its connection.', TenantNotMoved::lockLost($tenant, $dedicated)->getMessage());
        self::assertSame('The tenant "retail" was not moved to "tenant_retail": its placement changed while its rows were copied.', TenantNotMoved::placementChanged($tenant, $dedicated)->getMessage());
        self::assertSame('The tenant "retail" was not moved to "tenant_retail": the move was stopped by signal 15.', TenantNotMoved::stopped($tenant, $dedicated, 15)->getMessage());
        self::assertSame('The tenant "retail" lives in "tenant_retail", not in "shared": nothing was deleted.', TenantNotPurged::livesElsewhere($tenant, $dedicated, Placement::shared())->getMessage());
        self::assertSame('The tenant "retail" lives in "tenant_retail": its rows there are not those of a former database.', TenantNotPurged::livesThere($tenant, $dedicated)->getMessage());
        self::assertSame('Rows of the tenant "retail" in "shared" are missing from "tenant_retail" (invoice: 2, party: 1): nothing was deleted.', TenantNotPurged::missing($tenant, Placement::shared(), $dedicated, ['invoice' => 2, 'party' => 1])->getMessage());
        self::assertSame('The tables note, receipt are not tenant-scoped, but their rows reference rows of the tenant: a move does not copy them, and emptying the source would lose them. Scope them to the tenant, or keep the source with --keep-source.', TenantNotCopyable::unreached(['note', 'receipt'])->getMessage());
        self::assertSame('The tables note, receipt are not tenant-scoped, but their rows reference rows of the tenant, and the database holds rows of the tenant already: deleting those would lose the rows that reference them. Scope the tables to the tenant, or remove these rows yourself.', TenantNotCopyable::unreachedWhereRowsAreReplaced(['note', 'receipt'])->getMessage());
        self::assertSame('The Messenger transport "async" is on the Doctrine connection "tenants", which follows the active tenant to its database: a message sent in a tenant would be written there, where no worker reads it. Give the queue a connection of its own on the shared database, such as doctrine://messenger, or use Redis.', QueueFollowsTenant::onConnection('async', 'tenants')->getMessage());
    }

    public function testAMoveThatFailedKeepsItsCause(): void
    {
        $cause = new RuntimeException('Duplicate key.');
        $notMoved = TenantNotMoved::because(TenantId::fromString('retail'), Placement::shared(), $cause);

        self::assertSame('The tenant "retail" was not moved to "shared": Duplicate key.', $notMoved->getMessage());
        self::assertSame($cause, $notMoved->getPrevious());
        self::assertSame(0, $notMoved->getCode());
        self::assertInstanceOf(DomainError::class, $notMoved);
    }
}

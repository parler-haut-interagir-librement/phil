<?php

declare(strict_types=1);

namespace Phil\OwnershipTransferBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Exception as DbalException;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\OwnershipTransfer\Exception\TransferNotPending;
use Phil\OwnershipTransfer\NamedAdministrators;
use Phil\OwnershipTransfer\OwnershipTransfers;
use Phil\OwnershipTransfer\ResourceRef;
use Phil\OwnershipTransfer\Status;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\DbalOwnershipTransferStore;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\DbalTransaction;
use Phil\OwnershipTransferBundle\Infrastructure\Doctrine\OwnershipTransferTables;
use Phil\OwnershipTransferBundle\Tests\Unit\Fixture\DbalOwnerRegistry;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * A database that refuses to record a transfer leaves the resource with its owner.
 */
#[CoversClass(DbalTransaction::class)]
final class DbalTransactionTest extends TestCase
{
    private Connection $connection;

    private DbalOwnerRegistry $owners;

    private OwnershipTransfers $transfers;

    private ResourceRef $page;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (OwnershipTransferTables::configure(Schema::editor()->create())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }

        $this->owners = new DbalOwnerRegistry($this->connection);
        $this->page = new ResourceRef('page', 'p1');
        $this->owners->own($this->page, 'ana');
        $this->transfers = new OwnershipTransfers(new DbalOwnershipTransferStore($this->connection), $this->owners, new MockClock('2026-06-01 10:00:00 UTC'), null, new NamedAdministrators(['admin']), transaction: new DbalTransaction($this->connection));
    }

    public function testAnAcceptanceThatIsNotRecordedMovesNothing(): void
    {
        $offer = $this->transfers->offer($this->page, 'ana', 'bob');
        $this->refuse('UPDATE', Status::Accepted);

        try {
            $this->transfers->accept($offer->id, 'bob');
            self::fail('The acceptance was recorded.');
        } catch (DbalException) {
        }

        self::assertSame('ana', $this->owners->ownerOf($this->page));
        self::assertSame(Status::Pending, $this->transfers->find($offer->id)?->status);
    }

    public function testAForcedTransferThatIsNotRecordedMovesNothing(): void
    {
        $offer = $this->transfers->offer($this->page, 'ana', 'bob');
        $this->refuse('INSERT', Status::Forced);

        try {
            $this->transfers->force($this->page, 'admin', 'cleo', 'Request 12');
            self::fail('The transfer was recorded.');
        } catch (DbalException) {
        }

        self::assertSame('ana', $this->owners->ownerOf($this->page));
        self::assertSame(Status::Pending, $this->transfers->find($offer->id)?->status);
    }

    public function testWhatIsRecordedStays(): void
    {
        $this->transfers->accept($this->transfers->offer($this->page, 'ana', 'bob')->id, 'bob');

        self::assertFalse($this->connection->isTransactionActive());
        self::assertSame('bob', $this->owners->ownerOf($this->page));
    }

    public function testAnOfferThatNoLongerWaitsStaysRecordedAsEnded(): void
    {
        $offer = $this->transfers->offer($this->page, 'ana', 'bob');
        $this->owners->own($this->page, 'cleo');

        try {
            $this->transfers->accept($offer->id, 'bob');
            self::fail('A stale offer was accepted.');
        } catch (TransferNotPending) {
        }

        self::assertSame(Status::Cancelled, $this->transfers->find($offer->id)?->status);
    }

    private function refuse(string $write, Status $status): void
    {
        $this->connection->executeStatement(\sprintf(
            "CREATE TRIGGER refuse BEFORE %s ON %s WHEN NEW.status = '%s' BEGIN SELECT RAISE(ABORT, 'refused'); END",
            $write,
            OwnershipTransferTables::TRANSFERS,
            $status->value,
        ));
    }
}

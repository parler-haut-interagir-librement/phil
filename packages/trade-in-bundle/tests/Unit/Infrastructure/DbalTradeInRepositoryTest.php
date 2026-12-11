<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\TradeInBundle\Domain\Exception\InvalidTradeIn;
use Phil\TradeInBundle\Domain\Repository\TradeInRepository;
use Phil\TradeInBundle\Infrastructure\Doctrine\DbalTradeInRepository;
use Phil\TradeInBundle\Infrastructure\Doctrine\DbalTransactions;
use Phil\TradeInBundle\Infrastructure\Doctrine\TradeInTables;
use PHPUnit\Framework\Attributes\CoversClass;
use RuntimeException;
use UnexpectedValueException;

#[CoversClass(DbalTradeInRepository::class)]
#[CoversClass(DbalTransactions::class)]
final class DbalTradeInRepositoryTest extends TradeInRepositoryContract
{
    private Connection $connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = self::connection();
    }

    public function testTheColumnsTheQueriesRead(): void
    {
        $repository = new DbalTradeInRepository($this->connection);
        $repository->save(TradeIns::paidInCash());
        $repository->save(TradeIns::quoted('T-2'));

        self::assertSame(
            [['id' => 'T-1', 'holder' => 'C-1', 'status' => 'paid', 'closed_at' => '2026-12-02 11:00:00.000000'], ['id' => 'T-2', 'holder' => 'C-1', 'status' => 'quoted', 'closed_at' => null]],
            $this->connection->fetchAllAssociative('SELECT id, holder, status, closed_at FROM '.TradeInTables::TRADE_INS.' ORDER BY id'),
        );
    }

    public function testASaveThatChangesNothingInsertsNothing(): void
    {
        $repository = new DbalTradeInRepository($this->connection);
        $tradeIn = TradeIns::quoted();
        $repository->save($tradeIn);
        $repository->save($tradeIn);

        self::assertSame(1, $this->connection->fetchOne('SELECT COUNT(*) FROM '.TradeInTables::TRADE_INS));
    }

    public function testADocumentTheBundleRefusesIsNotRead(): void
    {
        $this->connection->insert(TradeInTables::TRADE_INS, ['id' => 'T-1', 'holder' => 'C-1', 'status' => 'quoted', 'document' => '{}']);

        $this->expectException(InvalidTradeIn::class);

        new DbalTradeInRepository($this->connection)->find('T-1');
    }

    public function testARowWithoutADocumentIsNotRead(): void
    {
        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIs('A row of the trade-ins has no identifier or no document.');

        new DbalTradeInRepository($this->rowsOf([['id' => 'T-1', 'document' => null]]))->find('T-1');
    }

    public function testARowWithoutAnIdentifierIsNotRead(): void
    {
        $this->expectException(UnexpectedValueException::class);

        new DbalTradeInRepository($this->rowsOf([['document' => '{}']]))->find('T-1');
    }

    public function testAChangeThatFailsIsRolledBack(): void
    {
        $repository = new DbalTradeInRepository($this->connection);

        try {
            new DbalTransactions($this->connection)->run(static function () use ($repository): never {
                $repository->save(TradeIns::quoted());

                throw new RuntimeException('Failed.');
            });
        } catch (RuntimeException) {
        }

        self::assertNull($repository->find('T-1'));
        self::assertSame('done', new DbalTransactions($this->connection)->run(static fn (): string => 'done'));
    }

    public static function connection(): Connection
    {
        $connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $platform = $connection->getDatabasePlatform();

        foreach (TradeInTables::configure(Schema::editor()->create(), $platform)->toSql($platform) as $sql) {
            $connection->executeStatement($sql);
        }

        return $connection;
    }

    #[Override]
    protected function repository(): TradeInRepository
    {
        return new DbalTradeInRepository($this->connection);
    }

    /**
     * @param list<array<string, mixed>> $rows
     */
    private function rowsOf(array $rows): Connection
    {
        $connection = self::createStub(Connection::class);
        $connection->method('fetchAllAssociative')->willReturn($rows);

        return $connection;
    }
}

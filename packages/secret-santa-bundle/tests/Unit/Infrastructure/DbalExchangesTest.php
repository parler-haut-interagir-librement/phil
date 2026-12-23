<?php

declare(strict_types=1);

namespace Phil\SecretSantaBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Schema\Schema;
use Override;
use Phil\SecretSantaBundle\Domain\Contract\ExchangeRepository;
use Phil\SecretSantaBundle\Domain\Exchange\Delivery;
use Phil\SecretSantaBundle\Domain\Exchange\Exchange;
use Phil\SecretSantaBundle\Infrastructure\Doctrine\DbalExchanges;
use Phil\SecretSantaBundle\Infrastructure\Doctrine\SecretSantaTables;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(DbalExchanges::class)]
#[CoversClass(SecretSantaTables::class)]
final class DbalExchangesTest extends ExchangeRepositoryContract
{
    private Connection $connection;

    public function testNoColumnHoldsAPair(): void
    {
        $repository = $this->repository();
        $repository->add(new Exchange('noel', 'olivia', ['ana', 'ben'], Delivery::InPerson));

        self::assertSame(['exchange', 'id', 'giver', 'seq', 'question', 'answer', 'asked_at'], $this->connection->fetchFirstColumn("SELECT name FROM pragma_table_info('".SecretSantaTables::QUESTION."')"));
        self::assertSame(['exchange', 'participant', 'address'], $this->connection->fetchFirstColumn("SELECT name FROM pragma_table_info('".SecretSantaTables::PARTICIPANT."')"));
    }

    public function testAFailedAdditionLeavesNoParticipant(): void
    {
        $repository = $this->repository();
        $repository->add(new Exchange('noel', 'olivia', ['ana', 'ben'], Delivery::InPerson));

        $this->connection->delete(SecretSantaTables::EXCHANGE, ['id' => 'noel']);

        self::assertFalse($repository->add(new Exchange('noel', 'olivia', ['ana', 'ben'], Delivery::InPerson)));
        self::assertNull($repository->find('noel'));
    }

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);

        foreach (SecretSantaTables::configure(Schema::editor()->create())->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    #[Override]
    protected function repository(): ExchangeRepository
    {
        return new DbalExchanges($this->connection);
    }
}

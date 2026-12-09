<?php

declare(strict_types=1);

namespace Phil\PreordersBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use JsonException;
use Override;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\PreordersBundle\Domain\Contract\PreorderStore;
use Phil\PreordersBundle\Domain\Delivery;
use Phil\PreordersBundle\Domain\Preorder;
use Phil\PreordersBundle\Domain\PreorderLine;
use Phil\PreordersBundle\Domain\PreorderState;
use Phil\PreordersBundle\Domain\Release;
use Phil\PreordersBundle\Domain\ReleaseState;
use Phil\PreordersBundle\Infrastructure\Doctrine\DbalPreorderStore;
use Phil\PreordersBundle\Infrastructure\Doctrine\PreorderTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use UnexpectedValueException;

#[CoversClass(DbalPreorderStore::class)]
#[CoversClass(PreorderTables::class)]
final class DbalPreorderStoreTest extends PreorderStoreContract
{
    private Connection $connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $schema = PreorderTables::configure($this->connection->createSchemaManager()->introspectSchema(), $this->connection->getDatabasePlatform());

        foreach ($schema->toSql($this->connection->getDatabasePlatform()) as $sql) {
            $this->connection->executeStatement($sql);
        }
    }

    public function testTheLinesAreWrittenAsShortJson(): void
    {
        $this->testAPreorderIsKeptAndWrittenOver();

        self::assertSame('[["product:bôx/2",4,"on_release"]]', $this->connection->fetchOne('SELECT items FROM '.PreorderTables::PREORDERS));
        self::assertSame('2026-12-01 10:00:00.000000', $this->connection->fetchOne('SELECT placed_at FROM '.PreorderTables::PREORDERS));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function damagedRows(): iterable
    {
        yield 'no line' => ['[]', 'A stored pre-order has no line.'];
        yield 'not a list' => ['[{"reference":"x"}]', 'A stored pre-order line is not [reference, quantity, delivery].'];
        yield 'a quantity in text' => ['[["x","1","on_release"]]', 'A stored pre-order line is not [reference, quantity, delivery].'];
        yield 'a number for reference' => ['[[1,1,"on_release"]]', 'A stored pre-order line is not [reference, quantity, delivery].'];
        yield 'no delivery' => ['[["x",1]]', 'A stored pre-order line is not [reference, quantity, delivery].'];
        yield 'a bare number' => ['1', 'A stored pre-order line is not [reference, quantity, delivery].'];
        yield 'a scalar' => ['[1]', 'A stored pre-order line is not [reference, quantity, delivery].'];
    }

    #[DataProvider('damagedRows')]
    public function testADamagedRowIsRefused(string $items, string $message): void
    {
        $this->connection->insert(PreorderTables::PREORDERS, ['order_number' => '1', 'release_key' => 'deck', 'items' => $items, 'placed_at' => '2026-12-01 10:00:00.000000', 'announced_total' => 2_000, 'currency' => 'CAD', 'state' => 'open']);

        $this->expectExceptionObject(new UnexpectedValueException($message));
        $this->store()->findPreorder('1');
    }

    public function testADamagedDateIsRefused(): void
    {
        $this->connection->insert(PreorderTables::RELEASES, ['release_key' => 'deck', 'expected_on' => '2027-03-01', 'state' => 'announced']);

        $this->expectExceptionObject(new UnexpectedValueException('"2027-03-01" is not a stored date.'));
        $this->store()->findRelease('deck');
    }

    public function testSavingOneLeavesTheOthersAlone(): void
    {
        $store = $this->store();
        $at = new DateTimeImmutable('2026-12-01 10:00:00', new DateTimeZone('UTC'));
        $deck = Release::announce('deck', $at);
        $store->saveRelease($deck);
        $store->saveRelease(Release::announce('other', $at));

        $first = Preorder::place('1', 'deck', [new PreorderLine('x', 1, Delivery::OnRelease)], Money::of(2_000, Currency::of('CAD')), $at);
        $store->savePreorder($first);
        $store->savePreorder(Preorder::place('2', 'deck', [new PreorderLine('x', 1, Delivery::OnRelease)], Money::of(2_000, Currency::of('CAD')), $at));

        $deck->lock($at);
        $store->saveRelease($deck);
        $first->notice($at);
        $first->bill($at);

        $store->savePreorder($first);

        self::assertSame(ReleaseState::Locked, $store->findRelease('deck')?->state());
        self::assertSame(ReleaseState::Announced, $store->findRelease('other')?->state());
        self::assertSame(PreorderState::Billed, $store->findPreorder('1')?->state());
        self::assertSame(PreorderState::Open, $store->findPreorder('2')?->state());
        self::assertSame(2, $this->connection->fetchOne('SELECT COUNT(*) FROM '.PreorderTables::RELEASES));
    }

    public function testLinesNestedTooDeepAreRefused(): void
    {
        $this->connection->insert(PreorderTables::PREORDERS, ['order_number' => '1', 'release_key' => 'deck', 'items' => '[[["x"],1,"on_release"]]', 'placed_at' => '2026-12-01 10:00:00.000000', 'announced_total' => 2_000, 'currency' => 'CAD', 'state' => 'open']);

        $this->expectException(JsonException::class);
        $this->store()->findPreorder('1');
    }

    #[Override]
    protected function store(): PreorderStore
    {
        return new DbalPreorderStore($this->connection);
    }
}

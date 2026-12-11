<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Tests\Unit\Infrastructure;

use Doctrine\DBAL\Connection;
use Override;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\TradeInBundle\Domain\Condition;
use Phil\TradeInBundle\Domain\Repository\BuylistRepository;
use Phil\TradeInBundle\Domain\ValueObject\BuylistPrice;
use Phil\TradeInBundle\Infrastructure\Doctrine\DbalBuylistRepository;
use Phil\TradeInBundle\Infrastructure\Doctrine\TradeInTables;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use UnexpectedValueException;

#[CoversClass(DbalBuylistRepository::class)]
final class DbalBuylistRepositoryTest extends BuylistRepositoryContract
{
    private Connection $connection;

    #[Override]
    protected function setUp(): void
    {
        $this->connection = DbalTradeInRepositoryTest::connection();
    }

    public function testTheRowOfAPrice(): void
    {
        new DbalBuylistRepository($this->connection)->save(BuylistPrice::of('CARD-1', Condition::LikeNew, Money::of(250, Currency::of('CAD')), 4));

        self::assertEquals(
            [['sku' => 'CARD-1', 'item_condition' => 'like_new', 'currency' => 'CAD', 'cash' => 250, 'unit_limit' => 4]],
            $this->connection->fetchAllAssociative('SELECT sku, item_condition, currency, cash, unit_limit FROM '.TradeInTables::BUYLIST),
        );
    }

    /**
     * @return iterable<string, array{array<string, mixed>}>
     */
    public static function foreignRows(): iterable
    {
        $row = ['sku' => 'CARD-1', 'item_condition' => 'good', 'currency' => 'CAD', 'cash' => '100', 'unit_limit' => null];

        yield 'a SKU not a string' => [['sku' => 1] + $row];
        yield 'an unknown condition' => [['item_condition' => 'mint'] + $row];
        yield 'a condition not a string' => [['item_condition' => 1] + $row];
        yield 'a currency not a string' => [['currency' => null] + $row];
        yield 'a price not a number' => [['cash' => 'ten'] + $row];
        yield 'a limit not a number' => [['unit_limit' => 'two'] + $row];
    }

    /**
     * @param array<string, mixed> $row
     */
    #[DataProvider('foreignRows')]
    public function testARowTheBundleDidNotWriteIsNotRead(array $row): void
    {
        $connection = self::createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturn($row);

        $this->expectException(UnexpectedValueException::class);
        $this->expectExceptionMessageIs('A row of the buylist is not one the bundle wrote.');

        new DbalBuylistRepository($connection)->find('CARD-1', Condition::Good);
    }

    public function testNumbersReadAsText(): void
    {
        $connection = self::createStub(Connection::class);
        $connection->method('fetchAssociative')->willReturn(['sku' => 'CARD-1', 'item_condition' => 'good', 'currency' => 'CAD', 'cash' => '100', 'unit_limit' => '3']);

        self::assertEquals(BuylistPrice::of('CARD-1', Condition::Good, Money::of(100, Currency::of('CAD')), 3), new DbalBuylistRepository($connection)->find('CARD-1', Condition::Good));
    }

    #[Override]
    protected function repository(): BuylistRepository
    {
        return new DbalBuylistRepository($this->connection);
    }
}

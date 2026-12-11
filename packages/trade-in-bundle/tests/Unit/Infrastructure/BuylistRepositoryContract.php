<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Tests\Unit\Infrastructure;

use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\TradeInBundle\Domain\Condition;
use Phil\TradeInBundle\Domain\Repository\BuylistRepository;
use Phil\TradeInBundle\Domain\ValueObject\BuylistPrice;
use PHPUnit\Framework\TestCase;

/**
 * What every store of the buylist does.
 */
abstract class BuylistRepositoryContract extends TestCase
{
    abstract protected function repository(): BuylistRepository;

    public function testAPriceIsFoundAsItWasSaved(): void
    {
        $repository = $this->repository();
        $price = BuylistPrice::of('CARD-1', Condition::Good, Money::of(250, Currency::of('CAD')), 4);
        $repository->save($price);
        $repository->save(BuylistPrice::of('CARD-1', Condition::Fair, Money::of(1000, Currency::of('JPY'))));

        self::assertEquals($price, $repository->find('CARD-1', Condition::Good));
        self::assertEquals(BuylistPrice::of('CARD-1', Condition::Fair, Money::of(1000, Currency::of('JPY'))), $repository->find('CARD-1', Condition::Fair));
        self::assertNull($repository->find('CARD-1', Condition::Poor));
        self::assertNull($repository->find('CARD-2', Condition::Good));
    }

    public function testASaveReplacesThePriceOfTheItemInThatCondition(): void
    {
        $repository = $this->repository();
        $repository->save(BuylistPrice::of('CARD-1', Condition::Good, Money::of(250, Currency::of('CAD')), 4));
        $repository->save(BuylistPrice::of('CARD-1', Condition::Good, Money::of(200, Currency::of('CAD'))));

        self::assertEquals(BuylistPrice::of('CARD-1', Condition::Good, Money::of(200, Currency::of('CAD'))), $repository->find('CARD-1', Condition::Good));
        self::assertCount(1, $repository->ofSku('CARD-1'));
    }

    public function testThePricesOfAnItemFromTheBestConditionToTheWorst(): void
    {
        $repository = $this->repository();

        foreach ([Condition::Poor, Condition::New, Condition::Fair, Condition::LikeNew, Condition::Good] as $condition) {
            $repository->save(BuylistPrice::of('CARD-1', $condition, Money::of(100, Currency::of('CAD'))));
        }

        $repository->save(BuylistPrice::of('CARD-2', Condition::Good, Money::of(100, Currency::of('CAD'))));

        self::assertSame(Condition::cases(), array_map(static fn (BuylistPrice $price): Condition => $price->condition, $repository->ofSku('CARD-1')));
        self::assertSame([], $repository->ofSku('CARD-3'));
    }

    public function testARemovedPriceIsGone(): void
    {
        $repository = $this->repository();
        $repository->save(BuylistPrice::of('CARD-1', Condition::Good, Money::of(100, Currency::of('CAD'))));
        $repository->save(BuylistPrice::of('CARD-1', Condition::Fair, Money::of(50, Currency::of('CAD'))));
        $repository->remove('CARD-1', Condition::Good);
        $repository->remove('CARD-2', Condition::Good);

        self::assertNull($repository->find('CARD-1', Condition::Good));
        self::assertEquals([BuylistPrice::of('CARD-1', Condition::Fair, Money::of(50, Currency::of('CAD')))], $repository->ofSku('CARD-1'));
    }
}

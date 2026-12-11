<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\Money\Currency;
use Phil\Money\Money;
use Phil\TradeInBundle\Domain\Condition;
use Phil\TradeInBundle\Domain\Repository\BuylistRepository;
use Phil\TradeInBundle\Domain\ValueObject\BuylistPrice;
use Phil\TradeInBundle\Infrastructure\Memory\InMemoryBuylistRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryBuylistRepository::class)]
final class InMemoryBuylistRepositoryTest extends BuylistRepositoryContract
{
    public function testAResetForgetsEveryPrice(): void
    {
        $repository = new InMemoryBuylistRepository();
        $repository->save(BuylistPrice::of('CARD-1', Condition::Good, Money::of(100, Currency::of('CAD'))));
        $repository->reset();

        self::assertNull($repository->find('CARD-1', Condition::Good));
    }

    #[Override]
    protected function repository(): BuylistRepository
    {
        return new InMemoryBuylistRepository();
    }
}

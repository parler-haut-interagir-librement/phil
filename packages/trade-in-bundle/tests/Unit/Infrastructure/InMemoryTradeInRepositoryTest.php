<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Tests\Unit\Infrastructure;

use Override;
use Phil\TradeInBundle\Domain\Repository\TradeInRepository;
use Phil\TradeInBundle\Infrastructure\Memory\InMemoryTradeInRepository;
use PHPUnit\Framework\Attributes\CoversClass;

#[CoversClass(InMemoryTradeInRepository::class)]
final class InMemoryTradeInRepositoryTest extends TradeInRepositoryContract
{
    public function testAResetForgetsEveryTradeIn(): void
    {
        $repository = new InMemoryTradeInRepository();
        $repository->save(TradeIns::quoted());
        $repository->reset();

        self::assertNull($repository->find('T-1'));
    }

    #[Override]
    protected function repository(): TradeInRepository
    {
        return new InMemoryTradeInRepository();
    }
}

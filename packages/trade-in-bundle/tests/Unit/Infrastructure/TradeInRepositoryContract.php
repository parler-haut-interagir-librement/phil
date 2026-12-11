<?php

declare(strict_types=1);

namespace Phil\TradeInBundle\Tests\Unit\Infrastructure;

use Phil\TradeInBundle\Domain\Model\TradeIn;
use Phil\TradeInBundle\Domain\Repository\TradeInRepository;
use Phil\TradeInBundle\Domain\TradeInStatus;
use PHPUnit\Framework\TestCase;

/**
 * What every store of trade-ins does.
 */
abstract class TradeInRepositoryContract extends TestCase
{
    abstract protected function repository(): TradeInRepository;

    public function testATradeInIsFoundAsItWasSaved(): void
    {
        $repository = $this->repository();
        $tradeIn = TradeIns::paidInCash();
        $repository->save($tradeIn);

        self::assertEquals($tradeIn, $repository->find('T-1'));
        self::assertNull($repository->find('T-2'));
    }

    public function testASaveReplacesTheTradeInOfTheSameIdentifier(): void
    {
        $repository = $this->repository();
        $repository->save(TradeIns::quoted());
        $repository->save(TradeIns::declined());
        $repository->save(TradeIns::declined());

        self::assertSame(TradeInStatus::Declined, $repository->find('T-1')?->status());
        self::assertCount(1, $repository->ofHolder('C-1'));
    }

    public function testAChangeReachesTheStoreOnlyOnceSaved(): void
    {
        $repository = $this->repository();
        $repository->save(TradeIns::quoted());
        $repository->find('T-1')?->decline('No', TradeIns::at('2026-12-02'));

        self::assertSame(TradeInStatus::Quoted, $repository->find('T-1')?->status());
    }

    public function testTheTradeInsOfASellerByIdentifier(): void
    {
        $repository = $this->repository();
        $repository->save(TradeIns::quoted('T-3'));
        $repository->save(TradeIns::quoted('T-1'));
        $repository->save(TradeIns::quoted('T-2', 'C-2'));

        self::assertSame(['T-1', 'T-3'], $this->ids($repository->ofHolder('C-1')));
        self::assertSame([], $repository->ofHolder('C-3'));
    }

    public function testTheTradeInsPaidInAPeriodInTheOrderTheyWerePaid(): void
    {
        $repository = $this->repository();
        $repository->save(TradeIns::paidInCash('T-1', at: '2026-12-03 09:00:00'));
        $repository->save(TradeIns::paidInCredit('T-2', at: '2026-12-01 09:00:00'));
        $repository->save(TradeIns::paidInCash('T-0', at: '2026-12-01 09:00:00'));
        $repository->save(TradeIns::declined('T-3', at: '2026-12-01 09:00:00'));
        $repository->save(TradeIns::inspected('T-4', at: '2026-12-01 09:00:00'));

        self::assertSame(['T-0', 'T-2', 'T-1'], $this->ids($repository->paidBetween(TradeIns::at('2026-12-02 10:00:00'), TradeIns::at('2026-12-04 10:00:00.000001'))));
        self::assertSame(['T-0', 'T-2'], $this->ids($repository->paidBetween(TradeIns::at('2026-12-02 10:00:00'), TradeIns::at('2026-12-04 10:00:00'))), 'The end is excluded.');
        self::assertSame(['T-1'], $this->ids($repository->paidBetween(TradeIns::at('2026-12-04 10:00:00'), TradeIns::at('2026-12-05'))), 'The start is included.');
        self::assertSame(['T-1'], $this->ids($repository->paidBetween(TradeIns::at('2026-12-02 10:00:00.000001'), TradeIns::at('2026-12-05'))));
    }

    /**
     * @param list<TradeIn> $tradeIns
     *
     * @return list<string>
     */
    private function ids(array $tradeIns): array
    {
        return array_map(static fn (TradeIn $tradeIn): string => $tradeIn->id, $tradeIns);
    }
}

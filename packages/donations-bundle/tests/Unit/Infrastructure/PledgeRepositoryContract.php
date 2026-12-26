<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use DateTimeZone;
use Phil\DonationsBundle\Domain\Contract\PledgeRepository;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Domain\Donation\PledgeStatus;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\TestCase;

/**
 * What every store of the pledges does, run against each.
 */
abstract class PledgeRepositoryContract extends TestCase
{
    abstract protected function repository(): PledgeRepository;

    public function testAPledgeStoredReadsBackTheSame(): void
    {
        $repository = $this->repository();
        $pledge = $this->pledge('A-1', '2026-01-31 23:30', 'customer-1');
        $pledge->recordCharge(new DateTimeImmutable('2026-03-01T04:31:00Z'));
        $pledge->cancel(new DateTimeImmutable('2026-03-02T00:00:00Z'));
        $pledge->billThrough('subscription-1');

        $repository->add($pledge);

        $found = $repository->find($pledge->id);

        self::assertInstanceOf(Pledge::class, $found);
        self::assertSame('general', $found->fund);
        self::assertTrue($found->amount->equals(Money::of(2_500, Currency::of('CAD'))));
        self::assertSame('customer-1', $found->customer);
        self::assertSame('America/Toronto', $found->startedAt->getTimezone()->getName());
        self::assertSame('2026-01-31 23:30', $found->startedAt->format('Y-m-d H:i'));
        self::assertSame(PledgeStatus::Cancelled, $found->status());
        self::assertSame('2026-03-31 23:30', $found->nextDueAt()->format('Y-m-d H:i'));
        self::assertSame(2, $found->charges());
        self::assertSame('2026-03-02T00:00:00+00:00', $found->cancelledAt()?->setTimezone(new DateTimeZone('UTC'))->format(\DATE_ATOM));
        self::assertSame('subscription-1', $found->subscription());
        self::assertFalse($found->anonymous);
        self::assertNull($repository->find(Pledge::idFor('A-2', 'general')));
    }

    public function testAPledgeChangedIsStoredAgain(): void
    {
        $repository = $this->repository();
        $repository->add($this->pledge('A-1', '2026-01-15 09:30'));

        $found = $repository->find(Pledge::idFor('A-1', 'general'));
        self::assertInstanceOf(Pledge::class, $found);
        self::assertNull($found->customer);
        self::assertNull($found->cancelledAt());

        $found->pause();
        $repository->add($found);

        self::assertSame(PledgeStatus::Paused, $repository->find($found->id)?->status());
    }

    public function testAnAnonymousPledgeASubscriptionBills(): void
    {
        $repository = $this->repository();
        $billed = new Pledge(Pledge::idFor('A-1', 'general'), 'general', Money::of(2_500, Currency::of('CAD')), 'ab', new DateTimeImmutable('2026-01-01'), true);
        $billed->billThrough('subscription-1');

        $repository->add($billed);
        $repository->add($this->pledge('A-2', '2026-01-02 00:00', 'AB'));

        self::assertTrue($repository->find($billed->id)?->anonymous);
        self::assertSame([Pledge::idFor('A-2', 'general')], $this->ids($repository->due(new DateTimeImmutable('2027-01-01'), 10)), 'The subscription charges the other.');
        self::assertSame([$billed->id], $this->ids($repository->ofCustomer('ab')));
    }

    public function testTheActivePledgesOfAFund(): void
    {
        $repository = $this->repository();
        $repository->add($this->pledge('A-2', '2026-02-01 00:00'));
        $repository->add($this->pledge('A-1', '2026-03-01 00:00'));
        $repository->add($this->pledge('A-5', '2026-01-01 00:00'));
        $repository->add($this->pledge('A-3', '2026-01-01 00:00', fund: 'drive'));

        $paused = $this->pledge('A-4', '2026-01-01 00:00');
        $paused->pause();

        $repository->add($paused);

        self::assertSame([Pledge::idFor('A-5', 'general'), Pledge::idFor('A-2', 'general'), Pledge::idFor('A-1', 'general')], $this->ids($repository->active('general')));
        self::assertSame([Pledge::idFor('A-3', 'drive')], $this->ids($repository->active('drive')));
    }

    public function testThePledgesDueTheLongestDueFirst(): void
    {
        $repository = $this->repository();
        $repository->add($this->pledge('A-2', '2026-02-01 00:00'));
        $repository->add($this->pledge('A-1', '2026-03-01 00:00'));
        $repository->add($this->pledge('A-5', '2026-01-20 00:00'));
        $repository->add($this->pledge('A-3', '2026-11-15 00:00'));

        $paused = $this->pledge('A-4', '2026-01-01 00:00');
        $paused->pause();

        $repository->add($paused);

        $now = new DateTimeImmutable('2026-04-01 00:00', new DateTimeZone('America/Toronto'));
        self::assertSame([Pledge::idFor('A-5', 'general'), Pledge::idFor('A-2', 'general'), Pledge::idFor('A-1', 'general')], $this->ids($repository->due($now, 10)));
        self::assertSame([Pledge::idFor('A-5', 'general')], $this->ids($repository->due($now, 1)));
        self::assertSame([], $this->ids($repository->due($now, 0)));
        self::assertSame([], $this->ids($repository->due($now, -1)), 'A limit below nothing is nothing, never every pledge.');
        self::assertSame([Pledge::idFor('A-5', 'general')], $this->ids($repository->due(new DateTimeImmutable('2026-02-28 23:59', new DateTimeZone('America/Toronto')), 10)));
        self::assertSame([Pledge::idFor('A-5', 'general'), Pledge::idFor('A-2', 'general')], $this->ids($repository->due(new DateTimeImmutable('2026-03-01 00:00', new DateTimeZone('America/Toronto')), 10)));
    }

    public function testTheDonorsPledges(): void
    {
        $repository = $this->repository();
        $repository->add($this->pledge('A-2', '2026-02-01 00:00', 'customer-1'));
        $repository->add($this->pledge('A-1', '2026-03-01 00:00', 'customer-1'));

        $cancelled = $this->pledge('A-5', '2026-01-01 00:00', 'customer-1');
        $cancelled->cancel(new DateTimeImmutable('2026-02-02T00:00:00Z'));

        $repository->add($cancelled);
        $repository->add($this->pledge('A-3', '2026-01-01 00:00', 'customer-2'));

        self::assertSame([Pledge::idFor('A-5', 'general'), Pledge::idFor('A-2', 'general'), Pledge::idFor('A-1', 'general')], $this->ids($repository->ofCustomer('customer-1')));
        self::assertSame([], $repository->ofCustomer('customer-3'));
    }

    private function pledge(string $order, string $start, ?string $customer = null, string $fund = 'general'): Pledge
    {
        return new Pledge(Pledge::idFor($order, $fund), $fund, Money::of(2_500, Currency::of('CAD')), $customer, new DateTimeImmutable($start, new DateTimeZone('America/Toronto')));
    }

    /**
     * @param list<Pledge> $pledges
     *
     * @return list<string>
     */
    private function ids(array $pledges): array
    {
        return array_map(static fn (Pledge $pledge): string => $pledge->id, $pledges);
    }
}

<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\DonationsBundle\Application\Pledges;
use Phil\DonationsBundle\Domain\Donation\Pledge;
use Phil\DonationsBundle\Domain\Donation\PledgeStatus;
use Phil\DonationsBundle\Domain\Frequency;
use Phil\DonationsBundle\Infrastructure\InMemory\InMemoryPledges;
use Phil\DonationsBundle\Tests\Unit\AssertsRefusal;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(Pledges::class)]
final class PledgesTest extends TestCase
{
    use AssertsRefusal;

    public function testThePledgesDueAndTheirLines(): void
    {
        $store = new InMemoryPledges();
        $pledges = new Pledges($store);

        for ($order = 1; $order <= 3; ++$order) {
            $store->add($this->pledge('A-'.$order, '2026-0'.$order.'-10T10:00:00Z'));
        }

        $now = new DateTimeImmutable('2026-12-01T00:00:00Z');
        self::assertCount(3, $pledges->due($now));
        self::assertSame([Pledge::idFor('A-1', 'general')], array_map(static fn (Pledge $pledge): string => $pledge->id, $pledges->due($now, 1)));
        self::assertCount(1, $pledges->due($now, 0));
        self::assertCount(1, $pledges->due($now, -4));

        $line = $pledges->renewalLine($pledges->due($now)[0]);
        self::assertSame(Frequency::Monthly, $line->frequency);
        self::assertSame(Pledge::idFor('A-1', 'general'), $line->pledge);
    }

    public function testAtMostFiveHundredAreDue(): void
    {
        $store = new InMemoryPledges();

        for ($order = 1; $order <= Pledges::MAX_DUE + 1; ++$order) {
            $store->add($this->pledge('A-'.$order, '2026-01-10T10:00:00Z'));
        }

        self::assertCount(Pledges::MAX_DUE, new Pledges($store)->due(new DateTimeImmutable('2026-12-01T00:00:00Z'), Pledges::MAX_DUE + 1));
    }

    public function testADonorManagesTheirPledges(): void
    {
        $store = new RecordingPledges();
        $pledges = new Pledges($store);
        $store->add($this->pledge('A-1', '2026-01-10T10:00:00Z'));
        $id = Pledge::idFor('A-1', 'general');

        self::assertSame([$id], array_map(static fn (Pledge $pledge): string => $pledge->id, $pledges->ofCustomer('customer-1')));
        self::assertSame([], $pledges->ofCustomer('customer-2'));

        self::assertSame(PledgeStatus::Paused, $pledges->pause($id, new DateTimeImmutable('2026-02-01T00:00:00Z'))->status());
        self::assertSame(['active', 'paused'], $store->stored);

        $resumed = $pledges->resume($id, new DateTimeImmutable('2026-06-01T00:00:00Z'));
        self::assertSame(PledgeStatus::Active, $resumed->status());
        self::assertSame('2026-06-10', $resumed->nextDueAt()->format('Y-m-d'));
        self::assertSame(['active', 'paused', 'active'], $store->stored);

        self::assertSame(PledgeStatus::Cancelled, $pledges->cancel($id, new DateTimeImmutable('2026-07-01T00:00:00Z'))->status());
        self::assertSame(['active', 'paused', 'active', 'cancelled'], $store->stored);
    }

    public function testAnUnknownPledgeIsRefused(): void
    {
        self::assertRefused(static fn (): mixed => new Pledges(new InMemoryPledges())->cancel('p0', new DateTimeImmutable()), 'No pledge is known as "p0".');
    }

    private function pledge(string $order, string $start): Pledge
    {
        return new Pledge(Pledge::idFor($order, 'general'), 'general', Money::of(2_500, Currency::of('CAD')), 'customer-1', new DateTimeImmutable($start));
    }
}

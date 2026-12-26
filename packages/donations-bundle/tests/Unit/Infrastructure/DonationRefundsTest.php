<?php

declare(strict_types=1);

namespace Phil\DonationsBundle\Tests\Unit\Infrastructure;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Domain\Contract\RefundRepository;
use Phil\CommerceBundle\Domain\Event\OrderRefunded;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Model\Refund;
use Phil\CommerceBundle\Domain\Repository\PaymentRepository;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\DonationsBundle\Domain\Donation\Donation;
use Phil\DonationsBundle\Domain\Event\DonationRefunded;
use Phil\DonationsBundle\Domain\Frequency;
use Phil\DonationsBundle\Infrastructure\Commerce\DonationRefunds;
use Phil\DonationsBundle\Infrastructure\InMemory\InMemoryDonations;
use Phil\DonationsBundle\Tests\Unit\Fixture\Gifts;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DonationRefunds::class)]
#[CoversClass(DonationRefunded::class)]
final class DonationRefundsTest extends TestCase
{
    private const string AT = '2026-12-02T10:00:00Z';

    private CommerceFixture $commerce;

    private InMemoryDonations $donations;

    private RecordingDispatcher $events;

    /** @var array<string, Payment> */
    private array $payments = [];

    /** @var list<Refund> */
    private array $refunds = [];

    #[Override]
    protected function setUp(): void
    {
        $this->commerce = new CommerceFixture();
        $this->donations = new InMemoryDonations();
        $this->events = new RecordingDispatcher();
        $this->payments = [];
        $this->refunds = [];
    }

    /**
     * The order: gifts of 30.00 and 10.00, and 10.00 of delivery, taxes and a tip.
     */
    public function testEachGiftGivesBackThePartOfItsOrder(): void
    {
        $this->order(5_000);
        $payment = $this->payment(5_000);

        self::assertSame(800, $this->told($this->refund($payment, 1_000))->minorUnits);
        self::assertSame([2_400, 800], $this->nets());

        self::assertSame(3_200, $this->told($this->refund($payment, 4_000))->minorUnits);
        self::assertSame([0, 0], $this->nets());
        self::assertSame(['A-1#1', 'A-1#2', 'A-1#1', 'A-1#2'], array_map(static fn (object $event): string => $event instanceof DonationRefunded ? $event->donation : '', $this->events->dispatched));
    }

    public function testRoundingsNeverAddUp(): void
    {
        $this->order(7_000);
        $payment = $this->payment(7_000);

        foreach ([1, 1, 1, 6_997] as $amount) {
            $this->told($this->refund($payment, $amount));
        }

        self::assertSame([0, 0], $this->nets());
    }

    public function testTheSameRefundToldTwiceIsTakenOnce(): void
    {
        $this->order(5_000);
        $refund = $this->refund($this->payment(5_000), 1_000);

        self::assertSame(800, $this->told($refund)->minorUnits);
        self::assertSame(0, $this->told($refund)->minorUnits);
        self::assertSame([2_400, 800], $this->nets());
        self::assertCount(2, $this->events->dispatched);
    }

    public function testTwoPaymentsOfOneOrder(): void
    {
        $this->order(5_000);
        $first = $this->payment(2_500);
        $second = $this->payment(2_500);

        // Both executed before the first is told of: the second finds nothing left to take.
        $refunds = [$this->refund($first, 1_000), $this->refund($second, 1_500)];
        self::assertSame([2_000, 0], array_map(fn (Refund $refund): int => $this->told($refund)->minorUnits, $refunds));
        self::assertSame([1_500, 500], $this->nets());
    }

    public function testARefundNotStoredYetIsCountedFromItsEvent(): void
    {
        $this->order(5_000);
        $refund = Refund::grant($this->payment(5_000), Gifts::money(1_000), 'Changed their mind', 'admin', new DateTimeImmutable(self::AT));

        self::assertSame(800, $this->told($refund)->minorUnits);

        $this->refunds[] = $refund;
        self::assertSame(0, $this->told($refund)->minorUnits, 'Granted only, it still counts once.');
        self::assertSame(800, $this->told($this->refund(array_first($this->payments) ?? self::fail(), 2_000))->minorUnits, 'A refund only granted is not counted.');
    }

    public function testMoreThanTheOrderLeavesNothing(): void
    {
        $this->order(5_000);

        self::assertSame(4_000, $this->told($this->refund($this->payment(5_000), 6_000))->minorUnits);
        self::assertSame([0, 0], $this->nets());
    }

    public function testTheEventNamesTheTaxReceipt(): void
    {
        $this->order(5_000);
        $this->donations->change('A-1#1', static fn (Donation $donation) => $donation->recordTaxReceipt('2026-1'));
        $this->told($this->refund($this->payment(5_000), 1_000));

        $event = $this->events->dispatched[0];
        self::assertInstanceOf(DonationRefunded::class, $event);
        self::assertSame(['A-1#1', 'general', 'A-1', 600, '2026-1'], [$event->donation, $event->fund, $event->orderNumber, $event->amount->minorUnits, $event->taxReceipt]);
        self::assertEquals(new DateTimeImmutable(self::AT), $event->occurredAt());
    }

    public function testAnOrderThatIsFreeUnknownOrWithoutGiftsTakesNothing(): void
    {
        $this->commerce->add(Order::open('A-1', Gifts::money(0)->currency));
        $this->donations->add(Gifts::gift());
        $payment = $this->payment(5_000);

        self::assertSame(0, $this->told($this->refund($payment, 1_000))->minorUnits);
        self::assertSame(2_500, $this->donations->find('A-1#1')?->net()->minorUnits);

        $this->donations->add(Gifts::gift('A-9'));
        self::assertTrue($this->listener()(new OrderRefunded('A-9', 'r-1', 'p-1', null, null, Gifts::money(100), new DateTimeImmutable(self::AT)))->isZero());

        $this->donations = new InMemoryDonations();
        $this->commerce = new CommerceFixture();
        $this->store(5_000);
        self::assertSame(0, $this->told($this->refund($payment, 1_000))->minorUnits);
    }

    public function testWithoutADispatcher(): void
    {
        $this->order(5_000);
        $refund = $this->refund($this->payment(5_000), 5_000);

        self::assertSame(4_000, new DonationRefunds($this->donations, $this->commerce, ...$this->money())($this->event($refund))->minorUnits);
    }

    private function order(int $total): void
    {
        $this->store($total);

        foreach ([1 => 3_000, 2 => 1_000] as $position => $amount) {
            $this->donations->add(new Donation(Donation::idFor('A-1', $position), 'general', Gifts::money($amount), Frequency::OneTime, 'A-1', null, new DateTimeImmutable('2026-12-01T10:00:00Z')));
        }
    }

    private function store(int $total): void
    {
        $order = Order::open('A-1', Gifts::money(0)->currency);
        $order->add(Sellable::of(SellableReference::of('product', 'all'), 'Everything', Gifts::money($total), 'standard'), 1, Gifts::money($total));

        $this->commerce->add($order);
    }

    private function payment(int $amount): Payment
    {
        $payment = Payment::create($this->commerce->find('A-1') ?? self::fail(), 'card', Gifts::money($amount), new DateTimeImmutable(self::AT));

        return $this->payments[$payment->id] = $payment;
    }

    private function refund(Payment $payment, int $amount): Refund
    {
        $refund = Refund::grant($payment, Gifts::money($amount), 'Changed their mind', 'admin', new DateTimeImmutable(self::AT));
        $refund->execute('admin', new DateTimeImmutable(self::AT));

        return $this->refunds[] = $refund;
    }

    private function told(Refund $refund): Money
    {
        return $this->listener()($this->event($refund));
    }

    private function event(Refund $refund): OrderRefunded
    {
        return new OrderRefunded('A-1', $refund->id, $refund->paymentId, null, null, $refund->amount, new DateTimeImmutable(self::AT));
    }

    private function listener(): DonationRefunds
    {
        return new DonationRefunds($this->donations, $this->commerce, ...[...$this->money(), $this->events]);
    }

    /**
     * @return array{PaymentRepository, RefundRepository}
     */
    private function money(): array
    {
        $payments = self::createStub(PaymentRepository::class);
        $payments->method('forOrder')->willReturnCallback(fn (string $order): array => 'A-1' === $order ? array_values($this->payments) : []);
        $refunds = self::createStub(RefundRepository::class);
        $refunds->method('refundsOf')->willReturnCallback(fn (string $payment): array => array_values(array_filter($this->refunds, static fn (Refund $refund): bool => $refund->paymentId === $payment)));

        return [$payments, $refunds];
    }

    /**
     * @return list<int>
     */
    private function nets(): array
    {
        return array_map(static fn (Donation $donation): int => $donation->net()->minorUnits, $this->donations->ofOrder('A-1'));
    }
}

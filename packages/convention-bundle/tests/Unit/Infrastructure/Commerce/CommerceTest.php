<?php

declare(strict_types=1);

namespace Phil\ConventionBundle\Tests\Unit\Infrastructure\Commerce;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Domain\Event\OrderPurchased;
use Phil\CommerceBundle\Domain\Event\OrderRefunded;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Repository\OrderRepository;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\ConventionBundle\Application\Programme;
use Phil\ConventionBundle\Domain\Role;
use Phil\ConventionBundle\Domain\ValueObject\Fee;
use Phil\ConventionBundle\Domain\ValueObject\Session;
use Phil\ConventionBundle\Infrastructure\Commerce\SessionPurchases;
use Phil\ConventionBundle\Infrastructure\Commerce\SessionRefunds;
use Phil\ConventionBundle\Infrastructure\Commerce\SessionSellables;
use Phil\ConventionBundle\Infrastructure\Memory\InMemoryProgrammeStore;
use Phil\ConventionBundle\Tests\Unit\Fixture\RecordingDispatcher;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

#[CoversClass(SessionSellables::class)]
#[CoversClass(SessionPurchases::class)]
#[CoversClass(SessionRefunds::class)]
#[CoversClass(Programme::class)]
final class CommerceTest extends TestCase implements OrderRepository
{
    private Programme $programme;

    private RecordingDispatcher $events;

    private SessionSellables $sellables;

    private Session $paid;

    private Session $other;

    private Session $free;

    /** @var array<string, Order> */
    private array $orders = [];

    #[Override]
    protected function setUp(): void
    {
        $this->events = new RecordingDispatcher();
        $this->programme = new Programme(new InMemoryProgrammeStore(), new MockClock('2027-04-01 12:00:00', 'UTC'), events: $this->events);
        $room = $this->programme->addRoom('Hall', 4);
        $morning = $this->programme->addSlot('Matin', new DateTimeImmutable('2027-05-01 09:00 UTC'), new DateTimeImmutable('2027-05-01 13:00 UTC'));
        $evening = $this->programme->addSlot('Soir', new DateTimeImmutable('2027-05-01 19:00 UTC'), new DateTimeImmutable('2027-05-01 23:00 UTC'));
        $this->paid = $this->programme->schedule('Partie payante', $morning->id, $room->id, 1, 1, 2, fee: new Fee(1500, 'CAD'));
        $this->other = $this->programme->schedule('Autre partie', $evening->id, $room->id, 1, 1, 2, fee: new Fee(1000, 'CAD'));
        $this->free = $this->programme->schedule('Partie libre', $evening->id, $room->id);
        $this->sellables = new SessionSellables($this->programme, 'convention_seat');
    }

    #[Override]
    public function find(string $number): ?Order
    {
        return $this->orders[$number] ?? null;
    }

    #[Override]
    public function add(Order $order): void
    {
        $this->orders[$order->number] = $order;
    }

    public function testASeatOfAPaidSessionIsSoldAtItsFee(): void
    {
        $reference = SellableReference::of(SessionSellables::TYPE, $this->paid->id);

        self::assertTrue($this->sellables->supports('convention_session'));
        self::assertFalse($this->sellables->supports('course'));
        self::assertEquals(Sellable::of($reference, 'Partie payante', Money::of(1500, Currency::of('CAD')), 'convention_seat'), $this->sellables->resolve($reference));
    }

    public function testNothingIsSoldOfAFreeFullOrUnknownSession(): void
    {
        $this->programme->signUp($this->paid->id, 'ana', order: 'A-1');
        $this->programme->signUp($this->paid->id, 'ben', order: 'A-2');

        foreach ([$this->free->id, $this->paid->id, 'nope'] as $id) {
            self::assertNull($this->sellables->resolve(SellableReference::of(SessionSellables::TYPE, $id)), $id);
        }
    }

    public function testThePaidOrderSignsTheCustomerUp(): void
    {
        $this->order('A-1', 'ana', [$this->paid->id, $this->other->id], 2);
        $signUps = new SessionPurchases($this, $this->programme)($this->purchased('A-1'));

        self::assertCount(2, $signUps);
        self::assertSame([$this->paid->id, 'ana', Role::Player, 1, 'A-1'], [$signUps[0]->session, $signUps[0]->person, $signUps[0]->role, $signUps[0]->table, $signUps[0]->order]);
        self::assertSame($this->other->id, $signUps[1]->session);
        self::assertEquals($signUps, $this->programme->paidBy('A-1'));
    }

    public function testASignUpRefusedIsLeftOut(): void
    {
        $this->programme->signUp($this->paid->id, 'ana', order: 'A-0');
        $this->order('A-1', 'ana', [$this->paid->id, $this->other->id]);
        $this->order('A-2', 'ben', [$this->other->id]);
        $this->programme->cancelSession($this->other->id);
        $signUps = new SessionPurchases($this, $this->programme)($this->purchased('A-1'));

        self::assertSame([], new SessionPurchases($this, $this->programme)($this->purchased('A-2')));
        self::assertSame([], $signUps);
    }

    public function testTheSeatAfterOneRefusedIsTaken(): void
    {
        $this->programme->signUp($this->paid->id, 'ana', order: 'A-0');
        $this->order('A-1', 'ana', [$this->paid->id, $this->other->id]);
        $signUps = new SessionPurchases($this, $this->programme)($this->purchased('A-1'));

        self::assertCount(1, $signUps);
        self::assertSame($this->other->id, $signUps[0]->session);
    }

    public function testAnOrderUnknownOrOfAGuestSignsNobodyUp(): void
    {
        $this->order('A-1', null, [$this->paid->id]);
        $purchases = new SessionPurchases($this, $this->programme);

        self::assertSame([], $purchases($this->purchased('A-1')));
        self::assertSame([], $purchases($this->purchased('A-2')));
    }

    public function testOtherLinesAreLeft(): void
    {
        $order = Order::open('A-1', Currency::of('CAD'));
        $order->assignCustomer('ana');
        $order->add(Sellable::of(SellableReference::of('course', $this->paid->id), 'Cours', Money::of(100, Currency::of('CAD')), 'course'), 1, Money::of(100, Currency::of('CAD')));

        $seat = $this->sellables->resolve(SellableReference::of(SessionSellables::TYPE, $this->other->id));
        self::assertNotNull($seat);
        $order->add($seat, 1, $seat->unitPrice);
        $this->add($order);
        $signUps = new SessionPurchases($this, $this->programme)($this->purchased('A-1'));

        self::assertCount(1, $signUps);
        self::assertSame($this->other->id, $signUps[0]->session);
    }

    public function testARefundGivesUpTheSeatsItCovers(): void
    {
        $paid = $this->programme->signUp($this->paid->id, 'ana', order: 'A-1');
        $other = $this->programme->signUp($this->other->id, 'ana', order: 'A-1');
        $refunds = new SessionRefunds($this->programme);

        self::assertSame([], $refunds($this->refunded('A-1', 999, refund: 'R-4')));
        self::assertSame([], $refunds($this->refunded('A-1', 2500, 'EUR', 'R-3')));
        self::assertEquals([$paid], $refunds($this->refunded('A-1', 1500)));
        self::assertEquals([$other], $this->programme->paidBy('A-1'));
        self::assertEquals([$other], $refunds($this->refunded('A-1', 1000, refund: 'R-2')));
        self::assertSame([], $this->events->events);
    }

    public function testARefundOfTheWholeOrderGivesUpEverySeat(): void
    {
        $paid = $this->programme->signUp($this->paid->id, 'ana', order: 'A-1');
        $other = $this->programme->signUp($this->other->id, 'ana', order: 'A-1');

        self::assertEquals([$paid, $other], new SessionRefunds($this->programme)($this->refunded('A-1', 2500)));
        self::assertSame([], $this->programme->paidBy('A-1'));
    }

    public function testARefundSkipsASeatItCannotCoverForTheNext(): void
    {
        $paid = $this->programme->signUp($this->paid->id, 'ana', order: 'A-1');
        $other = $this->programme->signUp($this->other->id, 'ana', order: 'A-1');

        self::assertEquals([$other], new SessionRefunds($this->programme)($this->refunded('A-1', 1000)));
        self::assertEquals([$paid], $this->programme->paidBy('A-1'));
    }

    public function testARefundReceivedTwiceGivesUpItsSeatsOnce(): void
    {
        $paid = $this->programme->signUp($this->paid->id, 'ana', order: 'A-1');
        $other = $this->programme->signUp($this->other->id, 'ana', order: 'A-1');
        $refunds = new SessionRefunds($this->programme);

        self::assertEquals([$paid], $refunds($this->refunded('A-1', 1500)));
        self::assertSame([], $refunds($this->refunded('A-1', 1500)));
        self::assertEquals([$other], $this->programme->paidBy('A-1'));
        self::assertEquals([$other], $refunds($this->refunded('A-1', 1500, refund: 'R-2')));
    }

    /**
     * @param list<string> $sessions
     */
    private function order(string $number, ?string $customer, array $sessions, int $quantity = 1): void
    {
        $order = Order::open($number, Currency::of('CAD'));
        $order->assignCustomer($customer);

        foreach ($sessions as $session) {
            $sellable = $this->sellables->resolve(SellableReference::of(SessionSellables::TYPE, $session));
            self::assertNotNull($sellable);
            $order->add($sellable, $quantity, $sellable->unitPrice);
        }

        $this->add($order);
    }

    private function purchased(string $number): OrderPurchased
    {
        return new OrderPurchased($number, null, null, Money::zero(Currency::of('CAD')), new DateTimeImmutable());
    }

    private function refunded(string $number, int $minorUnits, string $currency = 'CAD', string $refund = 'R-1'): OrderRefunded
    {
        return new OrderRefunded($number, $refund, 'P-1', null, null, Money::of($minorUnits, Currency::of($currency)), new DateTimeImmutable());
    }
}

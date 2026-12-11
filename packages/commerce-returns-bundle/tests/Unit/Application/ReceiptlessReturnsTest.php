<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceReturnsBundle\Application\Contract\RecentPrices;
use Phil\CommerceReturnsBundle\Application\Returns;
use Phil\CommerceReturnsBundle\Application\ReturnsGateway;
use Phil\CommerceReturnsBundle\Application\ShopReasons;
use Phil\CommerceReturnsBundle\Domain\Event\ReturnStateChanged;
use Phil\CommerceReturnsBundle\Domain\Exception\ReturnRefused;
use Phil\CommerceReturnsBundle\Domain\Model\ReturnRequest;
use Phil\CommerceReturnsBundle\Domain\Rma\DeliveryRefund;
use Phil\CommerceReturnsBundle\Domain\Rma\ItemCondition;
use Phil\CommerceReturnsBundle\Domain\Rma\ReceiptlessMode;
use Phil\CommerceReturnsBundle\Domain\Rma\Resolution;
use Phil\CommerceReturnsBundle\Domain\Rma\ReturnReason;
use Phil\CommerceReturnsBundle\Domain\Rma\ReturnState;
use Phil\CommerceReturnsBundle\Domain\ValueObject\ReceiptlessPolicy;
use Phil\CommerceReturnsBundle\Domain\ValueObject\ReturnLine;
use Phil\CommerceReturnsBundle\Domain\ValueObject\ReturnPolicy;
use Phil\CommerceReturnsBundle\Domain\ValueObject\ShopReason;
use Phil\CommerceReturnsBundle\Tests\Unit\Support\CardGateway;
use Phil\CommerceReturnsBundle\Tests\Unit\Support\Events;
use Phil\CommerceReturnsBundle\Tests\Unit\Support\InMemoryOrders;
use Phil\CommerceReturnsBundle\Tests\Unit\Support\InMemoryPayments;
use Phil\CommerceReturnsBundle\Tests\Unit\Support\InMemoryReturns;
use Phil\CommerceReturnsBundle\Tests\Unit\Support\Recorders;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Returns without a receipt (LS-11): refused by default; otherwise valued at the lowest recent price, bounded per
 * customer and period, and settled as store credit or an exchange unless the shop refunds them.
 */
#[CoversClass(Returns::class)]
#[CoversClass(ReceiptlessPolicy::class)]
#[CoversClass(ReceiptlessMode::class)]
final class ReceiptlessReturnsTest extends TestCase
{
    private InMemoryOrders $orders;

    private InMemoryReturns $returns;

    private Payments $payments;

    private Recorders $recorders;

    private DateTimeImmutable $at;

    /** @var array<string, Money> the lowest recent price of each sellable */
    private array $prices;

    /** @var list<array{string, string, string, string}> what was asked of the prices: the sellable, the currency, since and until */
    private array $asked = [];

    #[Override]
    protected function setUp(): void
    {
        $this->orders = new InMemoryOrders();
        $this->returns = new InMemoryReturns();
        $this->payments = new Payments([new CardGateway(), new ReturnsGateway()], new InMemoryPayments());
        $this->recorders = new Recorders();
        $this->at = new DateTimeImmutable('2026-12-11 10:00:00');
        $this->prices = ['product:DICE' => $this->cad(1_250), 'product:BOOK' => $this->cad(4_000)];
    }

    public function testTheyAreRefusedByDefault(): void
    {
        $this->expectException(ReturnRefused::class);
        $this->expectExceptionMessageIsOrContains('The shop takes no goods back without a receipt.');

        new Returns($this->orders, $this->returns, $this->payments, prices: $this->prices())->requestWithoutReceipt('ada', Currency::of('CAD'), [$this->dice(1)], $this->at);
    }

    public function testTheyAreRefusedWithoutPrices(): void
    {
        $this->expectException(ReturnRefused::class);
        $this->expectExceptionMessageIsOrContains('The shop takes no goods back without a receipt.');

        new Returns($this->orders, $this->returns, $this->payments, receiptless: ReceiptlessPolicy::of(ReceiptlessMode::Refund))->requestWithoutReceipt('ada', Currency::of('CAD'), [$this->dice(1)], $this->at);
    }

    /**
     * Each unit is worth the lowest price it sold at over the policy's days, the restocking fee applying to the lines
     * the shop is not at fault for; the customer's returns without a receipt are locked before they are counted.
     */
    public function testEachUnitIsWorthItsLowestRecentPrice(): void
    {
        $return = $this->service()->requestWithoutReceipt('ada', Currency::of('CAD'), [$this->dice(2), ['line' => 'product:BOOK', 'quantity' => 1, 'reason' => ReturnReason::Defective]], $this->at);

        self::assertSame('no-receipt:ada', $return->orderNumber);
        self::assertTrue($return->isReceiptless());
        self::assertSame([['product:DICE', 2, 2_500, 2, 0], ['product:BOOK', 1, 4_000, 1, 0]], array_map(static fn (ReturnLine $line): array => [$line->line, $line->quantity, $line->linePaid, $line->lineQuantity, $line->returnedBefore], $return->lines()));
        self::assertSame([6_500, 'CAD', [], 0], [$return->value()->minorUnits, $return->currency()->code, $return->specialCharges(), $return->deliveryRefund()->minorUnits]);
        self::assertSame($return, $this->returns->findReturn($return->id));
        self::assertSame(['lock:no-receipt:ada', 'read:no-receipt:ada'], $this->returns->calls);
        self::assertSame([['product:DICE', 'CAD', '2026-11-26 10:00:00', '2026-12-11 10:00:00'], ['product:BOOK', 'CAD', '2026-11-26 10:00:00', '2026-12-11 10:00:00']], $this->asked);
    }

    public function testTheRequestIsTold(): void
    {
        $events = new Events();
        $service = new Returns($this->orders, $this->returns, $this->payments, dispatcher: $events, receiptless: ReceiptlessPolicy::of(ReceiptlessMode::Refund), prices: $this->prices());

        $return = $service->requestWithoutReceipt('ada', Currency::of('CAD'), [$this->dice(1)], $this->at);

        self::assertEquals([new ReturnStateChanged($return->id, 'no-receipt:ada', null, ReturnState::Requested, $this->at)], $events->dispatched);
    }

    public function testTheRestockingFeeApplies(): void
    {
        $return = $this->service(fee: 100_000)->requestWithoutReceipt('ada', Currency::of('CAD'), [$this->dice(2)], $this->at);

        self::assertSame([100_000, 2_250], [$return->restockingFee, $return->value()->minorUnits]);
    }

    /**
     * A sellable that did not sell over the days, or only in another currency, cannot come back without a receipt.
     */
    #[TestWith(['product:CUP'])]
    #[TestWith(['product:EURO'])]
    public function testASellableWithoutARecentPriceIsRefused(string $line): void
    {
        $this->prices['product:EURO'] = Money::of(1_000, Currency::of('EUR'));

        $this->expectException(ReturnRefused::class);
        $this->expectExceptionMessageIsOrContains($line.' did not sell over the last 15 days: without a receipt, nothing tells what it is worth.');

        $this->service()->requestWithoutReceipt('ada', Currency::of('CAD'), [['line' => $line, 'quantity' => 1, 'reason' => ReturnReason::Other]], $this->at);
    }

    /**
     * One return per customer over the period by default: a second is refused, another customer's is not, and one
     * that no longer holds — or was asked before the period — is not counted.
     */
    public function testEachCustomerIsHeldToTheNumberOfReturnsOverThePeriod(): void
    {
        $first = $this->service()->requestWithoutReceipt('ada', Currency::of('CAD'), [$this->dice(1)], $this->at);
        $this->service()->requestWithoutReceipt('bob', Currency::of('CAD'), [$this->dice(1)], $this->at);

        try {
            $this->service()->requestWithoutReceipt('ada', Currency::of('CAD'), [$this->dice(1)], $this->at->modify('+59 days'));
            self::fail('A second return without a receipt was accepted.');
        } catch (ReturnRefused $returnRefused) {
            self::assertSame('The customer reached the bound of returns without a receipt over 60 days.', $returnRefused->getMessage());
        }

        self::assertTrue($this->service()->requestWithoutReceipt('ada', Currency::of('CAD'), [$this->dice(1)], $this->at->modify('+60 days'))->isReceiptless(), 'A return asked at the very start of the period is no longer counted.');

        $this->service()->cancel($first->id, $this->at);
        $this->returns->returns = array_filter($this->returns->returns, static fn (ReturnRequest $return): bool => $return->id === $first->id);

        self::assertTrue($this->service()->requestWithoutReceipt('ada', Currency::of('CAD'), [$this->dice(1)], $this->at)->isReceiptless(), 'A cancelled return frees its place.');
    }

    /**
     * The value is bounded as well, the earlier returns of the period in the same currency counted.
     */
    public function testEachCustomerIsHeldToAValueOverThePeriod(): void
    {
        $service = $this->service(ReceiptlessPolicy::of(ReceiptlessMode::CreditOrExchange, 15, 60, null, 5_000));
        $service->requestWithoutReceipt('ada', Currency::of('CAD'), [$this->dice(2)], $this->at);
        $this->prices['product:DICE'] = Money::of(1_000, Currency::of('USD'));
        $service->requestWithoutReceipt('ada', Currency::of('USD'), [$this->dice(1)], $this->at);
        $this->prices['product:DICE'] = $this->cad(1_250);
        $this->prices['product:BOOK'] = $this->cad(2_501);

        try {
            $service->requestWithoutReceipt('ada', Currency::of('CAD'), [['line' => 'product:BOOK', 'quantity' => 1, 'reason' => ReturnReason::Other]], $this->at);
            self::fail('A return one cent over the bound was accepted.');
        } catch (ReturnRefused $returnRefused) {
            self::assertSame('The customer reached the bound of returns without a receipt over 60 days.', $returnRefused->getMessage());
        }

        self::assertSame(2_500, $service->requestWithoutReceipt('ada', Currency::of('CAD'), [$this->dice(2)], $this->at)->value()->minorUnits, 'Up to the bound, the earlier return in dollars not counted.');

        $this->expectException(ReturnRefused::class);

        $service->requestWithoutReceipt('ada', Currency::of('CAD'), [['line' => 'product:DICE', 'quantity' => 1, 'reason' => ReturnReason::Defective]], $this->at);
    }

    public function testARequesterIsHeldToTheRateLimiter(): void
    {
        $limiter = new RateLimiterFactory(['id' => 'returns', 'policy' => 'fixed_window', 'limit' => 1, 'interval' => '1 hour'], new InMemoryStorage());
        $service = new Returns($this->orders, $this->returns, $this->payments, limiter: $limiter, receiptless: ReceiptlessPolicy::of(ReceiptlessMode::Refund, maxReturns: null), prices: $this->prices());
        $service->requestWithoutReceipt('ada', Currency::of('CAD'), [$this->dice(1)], $this->at, 'ada');

        $this->expectExceptionObject(ReturnRefused::tooManyRequests());

        $service->requestWithoutReceipt('ada', Currency::of('CAD'), [$this->dice(1)], $this->at, 'ada');
    }

    public function testTheShopsReasonsApply(): void
    {
        $service = $this->service(reasons: new ShopReasons([ShopReason::of('scratched', ReturnReason::Damaged)]));

        $return = $service->requestWithoutReceipt('ada', Currency::of('CAD'), [['line' => 'product:DICE', 'quantity' => 1, 'shop_reason' => 'scratched']], $this->at, byStaff: true);

        self::assertSame([[ReturnReason::Damaged, 'scratched']], array_map(static fn (ReturnLine $line): array => [$line->reason, $line->shopReason], $return->lines()));

        self::assertTrue($service->requestWithoutReceipt('carl', Currency::of('CAD'), [['line' => 'product:BOOK', 'quantity' => 1, 'reason' => ReturnReason::Other]], $this->at)->isReceiptless(), 'An integration gives the reason alone.');

        $this->expectException(ReturnRefused::class);
        $this->expectExceptionMessageIsOrContains("The line product:BOOK names one of the shop's reasons of return.");

        $service->requestWithoutReceipt('bob', Currency::of('CAD'), [['line' => 'product:BOOK', 'quantity' => 1, 'reason' => ReturnReason::Other]], $this->at, byStaff: true);
    }

    /**
     * A customer is named by 1 to 53 visible characters, so that the order number it is kept under fits its column.
     */
    #[TestWith([''])]
    #[TestWith(['a b'])]
    #[TestWith(["ada\n"])]
    #[TestWith(['0123456789012345678901234567890123456789012345678901234'])]
    public function testACustomerIsNamedByVisibleCharacters(string $customer): void
    {
        $this->expectException(InvalidValue::class);

        $this->service()->requestWithoutReceipt($customer, Currency::of('CAD'), [$this->dice(1)], $this->at);
    }

    public function testACustomerOf53CharactersFits(): void
    {
        $customer = str_repeat('c', 53);

        self::assertSame(ReturnRequest::RECEIPTLESS.$customer, $this->service()->requestWithoutReceipt($customer, Currency::of('CAD'), [$this->dice(1)], $this->at)->orderNumber);
    }

    /**
     * Credit or exchange: store credit and an exchange settle it, a refund does not — no money leaves the till for
     * goods nobody can show were bought here.
     */
    public function testCreditOrExchangeRefusesARefund(): void
    {
        $return = $this->received($this->service());

        try {
            $this->service()->refund($return->id, $this->at);
            self::fail('A return without a receipt was refunded.');
        } catch (ReturnRefused $returnRefused) {
            self::assertSame(\sprintf('The return %s came back without a receipt: the shop settles it as store credit or an exchange only.', $return->id), $returnRefused->getMessage());
        }

        $settlement = $this->service()->credit($return->id, 'ada', $this->at);

        self::assertSame([1_250, Resolution::StoreCredit], [$settlement->credited->minorUnits, $return->resolution()]);
        self::assertSame([['ada', 1_250, 'Return '.$return->id, 'no-receipt:ada']], $this->recorders->credited);
    }

    /**
     * An exchange pays the new order; with no order to refund, what it does not take is the shortfall.
     */
    public function testAnExchangeLeavesTheRestAsTheShortfall(): void
    {
        $return = $this->received($this->service());
        $new = Order::open('B-1', Currency::of('CAD'));
        $new->add(Sellable::of(SellableReference::of('product', 'NEW'), 'New', $this->cad(1_000), 'standard'), 1, $this->cad(1_000));
        $new->place($this->at);

        $this->orders->add($new);

        $settlement = $this->service()->exchange($return->id, $new, $this->at);

        self::assertSame([1_000, [], 250], [$settlement->exchange?->amount->minorUnits, $settlement->refunds, $settlement->shortfall->minorUnits]);
    }

    /**
     * Refund: with no payment to take it back, the whole value is the shortfall, which the till pays out.
     */
    public function testARefundIsTheShortfallWhenTheShopRefunds(): void
    {
        $service = $this->service(ReceiptlessPolicy::of(ReceiptlessMode::Refund));
        $return = $this->received($service);

        $settlement = $service->refund($return->id, $this->at);

        self::assertSame([1_250, [], 1_250, Resolution::Refund], [$settlement->value->minorUnits, $settlement->refunds, $settlement->shortfall->minorUnits, $return->resolution()]);
    }

    /**
     * A return with a receipt is refunded whatever the policy of those without.
     */
    public function testAReturnWithAReceiptIsStillRefunded(): void
    {
        $order = $this->order('A-1');
        $return = $this->service()->request($order, [$this->dice(1)], $this->at);
        $this->service()->authorize($return->id, $this->at);
        $this->service()->receive($return->id, ['product:DICE' => ItemCondition::Resellable], $this->at);

        $this->service()->refund($return->id, $this->at);

        self::assertSame(Resolution::Refund, $return->resolution());
    }

    /**
     * An order numbered as the returns without a receipt are kept would read and lock a customer's: it takes none.
     */
    public function testAnOrderNumberedAsAReceiptlessReturnTakesNone(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('An order numbered no-receipt:ada cannot take returns: the start "no-receipt:" names the returns without a receipt.');

        $this->service()->request($this->order('no-receipt:ada'), [$this->dice(1)], $this->at);
    }

    #[TestWith([0, 30, 1, null])]
    #[TestWith([30, 0, 1, null])]
    #[TestWith([30, 30, 0, null])]
    #[TestWith([30, 30, null, 0])]
    public function testThePolicyLooksBackADayOrMoreAndBoundsByOneOrMore(int $priceDays, int $periodDays, ?int $maxReturns, ?int $maxValue): void
    {
        $this->expectException(InvalidValue::class);

        ReceiptlessPolicy::of(ReceiptlessMode::Refund, $priceDays, $periodDays, $maxReturns, $maxValue);
    }

    public function testThePolicyIsRefusedAndBoundsOneReturnOverThirtyDaysByDefault(): void
    {
        $policy = ReceiptlessPolicy::of();

        self::assertSame([ReceiptlessMode::Refused, false, 30, 30, 1, null], [$policy->mode, $policy->isEnabled(), $policy->priceDays, $policy->periodDays, $policy->maxReturns, $policy->maxValue]);
        self::assertSame([true, true], [ReceiptlessPolicy::of(ReceiptlessMode::CreditOrExchange, 1, 1, 1, 1)->isEnabled(), ReceiptlessPolicy::of(ReceiptlessMode::Refund)->isEnabled()]);
        self::assertSame([false, false, true], array_map(static fn (ReceiptlessMode $mode): bool => $mode->allowsRefund(), ReceiptlessMode::cases()));
    }

    private function service(?ReceiptlessPolicy $policy = null, int $fee = 0, ?ShopReasons $reasons = null): Returns
    {
        return new Returns(
            $this->orders,
            $this->returns,
            $this->payments,
            ReturnPolicy::of(30, false, $fee, DeliveryRefund::Never),
            [$this->recorders],
            $this->recorders,
            reasons: $reasons,
            receiptless: $policy ?? ReceiptlessPolicy::of(ReceiptlessMode::CreditOrExchange, 15, 60),
            prices: $this->prices(),
        );
    }

    private function prices(): RecentPrices
    {
        return new readonly class($this) implements RecentPrices {
            public function __construct(
                private ReceiptlessReturnsTest $test,
            ) {
            }

            #[Override]
            public function lowestPrice(SellableReference $sellable, Currency $currency, DateTimeImmutable $since, DateTimeImmutable $until): ?Money
            {
                return $this->test->lowestPrice($sellable, $currency, $since, $until);
            }
        };
    }

    /**
     * @internal the fake application's prices, kept when they are asked
     */
    public function lowestPrice(SellableReference $sellable, Currency $currency, DateTimeImmutable $since, DateTimeImmutable $until): ?Money
    {
        $this->asked[] = [$sellable->value(), $currency->code, $since->format('Y-m-d H:i:s'), $until->format('Y-m-d H:i:s')];

        return $this->prices[$sellable->value()] ?? null;
    }

    private function received(Returns $service): ReturnRequest
    {
        $return = $service->requestWithoutReceipt('ada', Currency::of('CAD'), [$this->dice(1)], $this->at);
        $service->authorize($return->id, $this->at);

        return $service->receive($return->id, ['product:DICE' => ItemCondition::Resellable], $this->at);
    }

    private function order(string $number): Order
    {
        $order = Order::open($number, Currency::of('CAD'));
        $order->add(Sellable::of(SellableReference::of('product', 'DICE'), 'Dice', $this->cad(1_500), 'standard'), 2, $this->cad(1_500));
        $order->place($this->at);

        $this->orders->add($order);

        return $order;
    }

    /**
     * @return array{line: string, quantity: int, reason: ReturnReason}
     */
    private function dice(int $quantity): array
    {
        return ['line' => 'product:DICE', 'quantity' => $quantity, 'reason' => ReturnReason::ChangedMind];
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}

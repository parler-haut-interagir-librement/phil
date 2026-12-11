<?php

declare(strict_types=1);

namespace Phil\CommerceReturnsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Phil\CommerceBundle\Application\Payments;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceReturnsBundle\Application\Returns;
use Phil\CommerceReturnsBundle\Application\ReturnsGateway;
use Phil\CommerceReturnsBundle\Application\ShopReasons;
use Phil\CommerceReturnsBundle\Domain\Exception\ReturnRefused;
use Phil\CommerceReturnsBundle\Domain\Rma\DeliveryRefund;
use Phil\CommerceReturnsBundle\Domain\Rma\ItemCondition;
use Phil\CommerceReturnsBundle\Domain\Rma\ReturnReason;
use Phil\CommerceReturnsBundle\Domain\ValueObject\ReturnLine;
use Phil\CommerceReturnsBundle\Domain\ValueObject\ReturnPolicy;
use Phil\CommerceReturnsBundle\Domain\ValueObject\ShopReason;
use Phil\CommerceReturnsBundle\Tests\Unit\Support\CardGateway;
use Phil\CommerceReturnsBundle\Tests\Unit\Support\InMemoryOrders;
use Phil\CommerceReturnsBundle\Tests\Unit\Support\InMemoryPayments;
use Phil\CommerceReturnsBundle\Tests\Unit\Support\InMemoryReturns;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

/**
 * The reasons of return the shop keeps, each under one of the module's: asked of the staff, optional for an
 * integration or a customer.
 */
#[CoversClass(ShopReasons::class)]
#[CoversClass(ShopReason::class)]
#[CoversClass(ReturnLine::class)]
#[CoversClass(Returns::class)]
final class ShopReasonsTest extends TestCase
{
    private ShopReasons $reasons;

    protected function setUp(): void
    {
        $this->reasons = new ShopReasons([ShopReason::of('scratched_disc', ReturnReason::Damaged), ShopReason::of('missing_parts', ReturnReason::Defective)]);
    }

    public function testTheyAreListedInTheShopsOrder(): void
    {
        self::assertSame([['scratched_disc', ReturnReason::Damaged, 'phil_commerce_returns.shop_reason.scratched_disc'], ['missing_parts', ReturnReason::Defective, 'phil_commerce_returns.shop_reason.missing_parts']], array_map(static fn (ShopReason $reason): array => [$reason->code, $reason->category, $reason->labelKey()], $this->reasons->all()));
        self::assertSame(ReturnReason::Defective, $this->reasons->get('missing_parts')->category);
    }

    public function testAnUnknownReasonIsRefused(): void
    {
        $this->expectException(ReturnRefused::class);
        $this->expectExceptionMessageIsOrContains('The shop keeps no reason of return lost.');

        $this->reasons->resolve([['line' => 'product:T', 'quantity' => 1, 'shop_reason' => 'lost']], false);
    }

    public function testAReasonIsListedOnce(): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('The reason of the shop lost is listed twice.');

        new ShopReasons([ShopReason::of('lost', ReturnReason::Other), ShopReason::of('lost', ReturnReason::Damaged)]);
    }

    #[TestWith([''])]
    #[TestWith(['Scratched'])]
    #[TestWith(['scratched disc'])]
    #[TestWith(["scratched\n"])]
    #[TestWith(['a23456789012345678901234567890123'])]
    public function testACodeIsLowercaseLettersDigitsAndUnderscores(string $code): void
    {
        $this->expectException(InvalidValue::class);

        ShopReason::of($code, ReturnReason::Other);
    }

    public function testACodeOf32CharactersFits(): void
    {
        self::assertSame('a2345678901234567890123456789_12', ShopReason::of('a2345678901234567890123456789_12', ReturnReason::Other)->code);
    }

    /**
     * A shop's reason gives the module's reason under it; a reason given alone stays; both agree or are refused.
     */
    public function testEachLineGetsTheModulesReason(): void
    {
        self::assertSame([
            ['line' => 'product:T', 'quantity' => 1, 'reason' => ReturnReason::Damaged, 'shop_reason' => 'scratched_disc'],
            ['line' => 'product:U', 'quantity' => 2, 'reason' => ReturnReason::ChangedMind, 'shop_reason' => null],
            ['line' => 'product:V', 'quantity' => 1, 'reason' => ReturnReason::Defective, 'shop_reason' => 'missing_parts'],
        ], $this->reasons->resolve([
            ['line' => 'product:T', 'quantity' => 1, 'shop_reason' => 'scratched_disc'],
            ['line' => 'product:U', 'quantity' => 2, 'reason' => ReturnReason::ChangedMind],
            ['line' => 'product:V', 'quantity' => 1, 'reason' => ReturnReason::Defective, 'shop_reason' => 'missing_parts'],
        ], false));
    }

    public function testAShopsReasonAndAnotherReasonAreRefused(): void
    {
        $this->expectException(ReturnRefused::class);
        $this->expectExceptionMessageIsOrContains('The line product:T names the reason of the shop scratched_disc, which is no "changed_mind".');

        $this->reasons->resolve([['line' => 'product:T', 'quantity' => 1, 'reason' => ReturnReason::ChangedMind, 'shop_reason' => 'scratched_disc']], false);
    }

    public function testALineSaysWhy(): void
    {
        $this->expectException(ReturnRefused::class);
        $this->expectExceptionMessageIsOrContains('The line product:T says why it comes back.');

        new ShopReasons()->resolve([['line' => 'product:T', 'quantity' => 1]], false);
    }

    /**
     * The staff names one of the shop's reasons; an integration or a customer may give the module's reason alone.
     */
    public function testTheStaffNamesOneOfTheShopsReasons(): void
    {
        $line = ['line' => 'product:T', 'quantity' => 1, 'reason' => ReturnReason::Other];

        self::assertSame(ReturnReason::Other, $this->reasons->resolve([$line], false)[0]['reason']);
        self::assertSame(ReturnReason::Other, new ShopReasons([ShopReason::of('lost', ReturnReason::Other)], false)->resolve([$line], true)[0]['reason'], 'The shop does not ask its staff.');
        self::assertSame(ReturnReason::Other, new ShopReasons()->resolve([$line], true)[0]['reason'], 'The shop keeps no reason of its own.');

        $this->expectException(ReturnRefused::class);
        $this->expectExceptionMessageIsOrContains("The line product:T names one of the shop's reasons of return.");

        $this->reasons->resolve([$line], true);
    }

    /**
     * A return keeps the shop's reason on its lines, its value and fee following the module's reason under it.
     */
    public function testAReturnKeepsTheShopsReason(): void
    {
        $orders = new InMemoryOrders();
        $order = Order::open('A-1', Currency::of('CAD'));
        $order->add(Sellable::of(SellableReference::of('product', 'CD'), 'CD', Money::of(2_000, Currency::of('CAD')), 'standard'), 2, Money::of(2_000, Currency::of('CAD')));
        $order->place(new DateTimeImmutable('2026-12-11 10:00:00'));

        $orders->add($order);
        $service = new Returns($orders, new InMemoryReturns(), new Payments([new CardGateway(), new ReturnsGateway()], new InMemoryPayments()), ReturnPolicy::of(30, false, 100_000, DeliveryRefund::Never), reasons: $this->reasons);

        $return = $service->request($order, [['line' => 'product:CD', 'quantity' => 1, 'shop_reason' => 'scratched_disc']], new DateTimeImmutable('2026-12-11 11:00:00'), byStaff: true);

        self::assertSame([[ReturnReason::Damaged, 'scratched_disc', 0]], array_map(static fn (ReturnLine $line): array => [$line->reason, $line->shopReason, $return->feeOn($line)], $return->lines()));
        self::assertSame('scratched_disc', $return->lines()[0]->receivedAs(ItemCondition::Damaged)->shopReason);
        self::assertNull($service->request($order, [['line' => 'product:CD', 'quantity' => 1, 'reason' => ReturnReason::Other]], new DateTimeImmutable('2026-12-11 11:00:00'))->lines()[0]->shopReason, 'An integration gives the reason alone.');
    }

    public function testALineReadBackKeepsItsShopsReasonAndAnOlderOneHasNone(): void
    {
        $line = ReturnLine::of('product:T', 1, ReturnReason::Damaged, 1_000, 1, shopReason: 'scratched_disc');

        self::assertSame('scratched_disc', ReturnLine::fromArray($line->toArray())->shopReason);
        self::assertNull(ReturnLine::fromArray(['line' => 'product:T', 'quantity' => 1, 'reason' => 'damaged', 'line_paid' => 1_000, 'line_quantity' => 1, 'condition' => null])->shopReason);
    }

    #[TestWith([''])]
    #[TestWith(['Scratched'])]
    #[TestWith(["scratched\n"])]
    #[TestWith(['a23456789012345678901234567890123'])]
    public function testALineNamesAShopsReasonByItsCode(string $code): void
    {
        $this->expectException(InvalidValue::class);
        $this->expectExceptionMessageIsOrContains('The line product:T names a reason of the shop of 1 to 32 lowercase letters, digits and underscores.');

        ReturnLine::of('product:T', 1, ReturnReason::Damaged, 1_000, 1, shopReason: $code);
    }
}

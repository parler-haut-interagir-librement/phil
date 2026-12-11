<?php

declare(strict_types=1);

namespace Phil\CommercePromotionsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Application\OrderModifier;
use Phil\CommerceBundle\Application\Port\SellableResolver;
use Phil\CommerceBundle\Domain\Adjustment\AdjustmentType;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Adjustment;
use Phil\CommerceBundle\Domain\ValueObject\PricingContext;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceCatalogBundle\Application\Contract\ProductCosts;
use Phil\CommerceCatalogBundle\Application\ProductSellables;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommercePromotionsBundle\Application\MarginFloor;
use Phil\CommercePromotionsBundle\Application\PromotionEvaluator;
use Phil\CommercePromotionsBundle\Application\PromotionProcessor;
use Phil\CommercePromotionsBundle\Domain\Model\Promotion;
use Phil\CommercePromotionsBundle\Domain\Promotion\MarginFloorAction;
use Phil\CommercePromotionsBundle\Domain\ValueObject\MarginBreach;
use Phil\CommercePromotionsBundle\Tests\Unit\Support\InMemoryProducts;
use Phil\CommercePromotionsBundle\Tests\Unit\Support\InMemoryPromotions;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * The margin floor of LS-08: the least margin a line keeps once its promotions are stacked.
 */
#[CoversClass(MarginFloor::class)]
#[CoversClass(MarginBreach::class)]
#[CoversClass(PromotionProcessor::class)]
final class MarginFloorTest extends TestCase
{
    private InMemoryPromotions $promotions;

    /** @var array<string, Money> */
    private array $costs;

    /** @var list<string> the SKUs whose cost was asked */
    private array $asked = [];

    #[Override]
    protected function setUp(): void
    {
        $this->promotions = new InMemoryPromotions();
        // A 10 % member discount, then 5.00 off on what it left: a rulebook of 30.00 comes to 22.00.
        $this->promotions->add(Promotion::percentOff('member', 'Member', 100_000, Currency::of('CAD')));
        $this->promotions->add(Promotion::amountOff('sale', 'Sale', $this->cad(500))->when(skus: ['BOOK'], after: ['member']));

        $this->costs = ['BOOK' => $this->cad(2_000)];
    }

    /**
     * At 20 %, units that cost 20.00 come to 25.00 at least: the member discount keeps its 3.00, the sale after it
     * keeps the 2.00 left above the floor.
     */
    public function testRefusingCutsTheLastPromotionBackToTheFloor(): void
    {
        $order = $this->order(['BOOK' => 1], MarginFloorAction::Refuse);

        self::assertSame([['product:BOOK', 'Member', -300, 'promotion:member'], ['product:BOOK', 'Sale', -200, 'promotion:sale']], $this->discounts($order));
        self::assertSame([], $this->floor(MarginFloorAction::Refuse)->breaches($order));
    }

    /**
     * A discount left with nothing above the floor is dropped, not kept at zero.
     */
    public function testADiscountWithNothingLeftIsDropped(): void
    {
        $this->costs['BOOK'] = $this->cad(2_160);

        self::assertSame([['product:BOOK', 'Member', -300, 'promotion:member']], $this->discounts($this->order(['BOOK' => 1], MarginFloorAction::Refuse)));
    }

    /**
     * A line priced under its floor already gets no discount when the floor refuses, and is named when it warns.
     */
    public function testALineAlreadyUnderItsFloorGetsNoDiscount(): void
    {
        $this->costs['BOOK'] = $this->cad(2_900);

        self::assertSame([], $this->discounts($this->order(['BOOK' => 1], MarginFloorAction::Refuse)));

        $order = $this->order(['BOOK' => 1], MarginFloorAction::Warn);

        self::assertSame([['product:BOOK', 2_200, 3_625, 2_900]], $this->breaches($this->floor(MarginFloorAction::Warn)->breaches($order)));
    }

    /**
     * Warning keeps the discounts, and names the line with what it comes to, its floor and its cost.
     */
    public function testWarningKeepsTheDiscountsAndNamesTheLine(): void
    {
        $order = $this->order(['BOOK' => 2], MarginFloorAction::Warn);

        self::assertSame([['product:BOOK', 'Member', -600, 'promotion:member'], ['product:BOOK', 'Sale', -500, 'promotion:sale']], $this->discounts($order));
        self::assertSame([['product:BOOK', 4_900, 5_000, 4_000]], $this->breaches($this->floor(MarginFloorAction::Warn)->breaches($order)));
    }

    /**
     * A line exactly at its floor, or without any discount under it, is no breach.
     */
    public function testALineAtItsFloorOrUndiscountedIsNoBreach(): void
    {
        $this->costs['BOOK'] = $this->cad(1_760);
        $order = $this->order(['BOOK' => 1], MarginFloorAction::Warn);

        self::assertSame([], $this->floor(MarginFloorAction::Warn)->breaches($order));

        $this->promotions = new InMemoryPromotions();
        $this->costs['BOOK'] = $this->cad(2_900);

        self::assertSame([], $this->floor(MarginFloorAction::Warn)->breaches($this->order(['BOOK' => 1], MarginFloorAction::Warn)));
    }

    /**
     * Without a cost, a cost in another currency or a cost of nothing, nothing is known of the margin: the discounts
     * stay. A line that is no product is never looked up.
     */
    public function testALineWithoutAKnownCostKeepsItsDiscounts(): void
    {
        $this->costs = ['D6' => Money::of(900, Currency::of('USD')), 'D20' => $this->cad(0)];
        $order = $this->order(['BOOK' => 1, 'D6' => 1, 'D20' => 1], MarginFloorAction::Refuse, gift: true);

        self::assertSame([['product:BOOK', 'Member', -300, 'promotion:member'], ['product:D6', 'Member', -100, 'promotion:member'], ['product:D20', 'Member', -150, 'promotion:member'], ['product:BOOK', 'Sale', -500, 'promotion:sale']], $this->discounts($order));
        self::assertSame([], $this->floor(MarginFloorAction::Refuse)->breaches($order));
        self::assertNotContains('CARD', $this->asked);
    }

    /**
     * A line without a cost before one with a cost stops nothing: the later line is still held to its floor.
     */
    public function testALineWithoutACostBeforeAnotherStopsNothing(): void
    {
        self::assertSame([['product:D6', 'Member', -100, 'promotion:member'], ['product:BOOK', 'Member', -300, 'promotion:member'], ['product:BOOK', 'Sale', -200, 'promotion:sale']], $this->discounts($this->order(['D6' => 1, 'BOOK' => 1], MarginFloorAction::Refuse)));
        self::assertSame([['product:BOOK', 2_200, 2_500, 2_000]], $this->breaches($this->floor(MarginFloorAction::Warn)->breaches($this->order(['D6' => 1, 'BOOK' => 1], MarginFloorAction::Warn))));
    }

    /**
     * A line weighs its own discounts only: neither another line's nor one on the order.
     */
    public function testALineWeighsItsOwnDiscountsOnly(): void
    {
        $order = $this->placed([
            Adjustment::of(AdjustmentType::Promotion, 'Member', $this->cad(-300), SellableReference::of('product', 'BOOK')),
            Adjustment::of(AdjustmentType::Promotion, 'Member', $this->cad(-900), SellableReference::of('product', 'D6')),
            Adjustment::of(AdjustmentType::Promotion, 'Order', $this->cad(-1_000)),
        ]);

        self::assertSame([], $this->floor(MarginFloorAction::Warn)->breaches($order));
    }

    public function testEveryLineBelowItsFloorIsNamed(): void
    {
        $this->costs = ['BOOK' => $this->cad(2_900), 'D6' => $this->cad(950)];
        $order = $this->placed([
            Adjustment::of(AdjustmentType::Promotion, 'Member', $this->cad(-300), SellableReference::of('product', 'BOOK')),
            Adjustment::of(AdjustmentType::Promotion, 'Member', $this->cad(-100), SellableReference::of('product', 'D6')),
        ]);

        self::assertSame([['product:BOOK', 2_700, 3_625, 2_900], ['product:D6', 900, 1_188, 950]], $this->breaches($this->floor(MarginFloorAction::Warn)->breaches($order)));
    }

    /**
     * The discounts kept come back as a list, those dropped leaving no gap.
     */
    public function testTheDiscountsKeptComeBackAsAList(): void
    {
        $order = $this->placed([]);
        $kept = $this->floor(MarginFloorAction::Refuse)->enforce($order, [
            Adjustment::of(AdjustmentType::Promotion, 'First', $this->cad(-500), SellableReference::of('product', 'BOOK')),
            Adjustment::of(AdjustmentType::Promotion, 'Second', $this->cad(-200), SellableReference::of('product', 'BOOK')),
            Adjustment::of(AdjustmentType::Promotion, 'Dice', $this->cad(-100), SellableReference::of('product', 'D6')),
        ]);

        self::assertSame([0, 1], array_keys($kept));
        self::assertSame([['First', -500], ['Dice', -100]], array_map(static fn (Adjustment $adjustment): array => [$adjustment->label, $adjustment->amount->minorUnits], $kept));
    }

    /**
     * Only the lines' own discounts are cut: a free shipping, on the order, stays as it is.
     */
    public function testAnAdjustmentOnTheOrderIsLeftAlone(): void
    {
        $free = Adjustment::of(AdjustmentType::Promotion, 'Free', $this->cad(0), neutral: true, origin: 'promotion:free');
        $order = $this->order(['BOOK' => 1], MarginFloorAction::Refuse);

        self::assertSame([$free], $this->floor(MarginFloorAction::Refuse)->enforce($order, [$free]));
    }

    /**
     * The floor is the cost over the share of the price that is not margin, rounded up to the minor unit.
     */
    #[TestWith([800, 200_000, 1_000])]
    #[TestWith([100, 300_000, 143])]
    #[TestWith([100, 0, 100])]
    #[TestWith([100, 999_999, 100_000_000])]
    public function testTheFloorIsRoundedUp(int $cost, int $margin, int $floor): void
    {
        $this->costs['BOOK'] = $this->cad($cost);
        $this->promotions = new InMemoryPromotions();
        $this->promotions->add(Promotion::percentOff('all', 'All', 1_000_000, Currency::of('CAD')));

        $order = $this->order(['BOOK' => 1], MarginFloorAction::Warn);

        self::assertSame([['product:BOOK', 0, $floor, $cost]], $this->breaches(new MarginFloor($this->costs(), $margin)->breaches($order)));
    }

    #[TestWith([-1])]
    #[TestWith([1_000_000])]
    public function testAMarginFloorIsUnderOneHundredPercent(int $margin): void
    {
        $this->expectException(InvalidValue::class);

        new MarginFloor($this->costs(), $margin);
    }

    private function floor(MarginFloorAction $action): MarginFloor
    {
        return new MarginFloor($this->costs(), 200_000, $action);
    }

    private function costs(): ProductCosts
    {
        return new readonly class($this) implements ProductCosts {
            public function __construct(
                private MarginFloorTest $test,
            ) {
            }

            #[Override]
            public function costOf(string $sku): ?Money
            {
                return $this->test->costOf($sku);
            }
        };
    }

    /**
     * @internal the fake catalogue's costs, read when they are asked
     */
    public function costOf(string $sku): ?Money
    {
        $this->asked[] = $sku;

        return $this->costs[$sku] ?? null;
    }

    /**
     * @param array<string, int> $lines SKU → quantity
     */
    private function order(array $lines, MarginFloorAction $action, bool $gift = false): Order
    {
        $clock = new MockClock(new DateTimeImmutable('2026-12-11T12:00:00Z'));
        $resolvers = [new ProductSellables(new InMemoryProducts(
            Product::create('BOOK', ProductKind::Physical, 'Rulebook', $this->cad(3_000), 'goods'),
            Product::create('D6', ProductKind::Physical, 'D6', $this->cad(1_000), 'goods'),
            Product::create('D20', ProductKind::Physical, 'D20', $this->cad(1_500), 'goods'),
        ))];
        $resolvers[] = new class implements SellableResolver {
            #[Override]
            public function supports(string $type): bool
            {
                return 'gift' === $type;
            }

            #[Override]
            public function resolve(SellableReference $reference): Sellable
            {
                return Sellable::of($reference, 'Gift card', Money::of(2_500, Currency::of('CAD')), 'exempt');
            }
        };
        $modifier = new OrderModifier($resolvers, [], [new PromotionProcessor(new PromotionEvaluator($this->promotions), $clock, $this->floor($action))]);
        $order = Order::open('1', Currency::of('CAD'));
        $context = PricingContext::of(1, $clock->now());

        foreach ($lines as $sku => $quantity) {
            $modifier->add($order, SellableReference::of('product', $sku), $quantity, $context);
        }

        if ($gift) {
            $modifier->add($order, SellableReference::of('gift', 'CARD'), 1, $context);
        }

        return $order;
    }

    /**
     * A rulebook of 30.00 and a die of 10.00, with the promotion adjustments given.
     *
     * @param list<Adjustment> $adjustments
     */
    private function placed(array $adjustments): Order
    {
        $order = Order::open('2', Currency::of('CAD'));
        $order->add(Sellable::of(SellableReference::of('product', 'BOOK'), 'Rulebook', $this->cad(3_000), 'goods'), 1, $this->cad(3_000));
        $order->add(Sellable::of(SellableReference::of('product', 'D6'), 'D6', $this->cad(1_000), 'goods'), 1, $this->cad(1_000));
        $order->replaceAdjustments(AdjustmentType::Promotion, $adjustments);

        return $order;
    }

    /**
     * @return list<array{string, string, int, ?string}>
     */
    private function discounts(Order $order): array
    {
        return array_map(static fn (Adjustment $adjustment): array => [$adjustment->line?->value() ?? '', $adjustment->label, $adjustment->amount->minorUnits, $adjustment->origin], $order->adjustments(AdjustmentType::Promotion));
    }

    /**
     * @param list<MarginBreach> $breaches
     *
     * @return list<array{string, int, int, int}>
     */
    private function breaches(array $breaches): array
    {
        return array_map(static fn (MarginBreach $breach): array => [$breach->line->value(), $breach->discounted->minorUnits, $breach->floor->minorUnits, $breach->cost->minorUnits], $breaches);
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}

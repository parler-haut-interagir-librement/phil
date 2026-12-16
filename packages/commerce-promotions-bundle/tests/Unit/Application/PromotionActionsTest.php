<?php

declare(strict_types=1);

namespace Phil\CommercePromotionsBundle\Tests\Unit\Application;

use DateTimeImmutable;
use Override;
use Phil\CommerceBundle\Application\Contract\SellableStock;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommercePromotionsBundle\Application\PromotionEvaluator;
use Phil\CommercePromotionsBundle\Application\PromotionGifts;
use Phil\CommercePromotionsBundle\Domain\Model\Promotion;
use Phil\CommercePromotionsBundle\Domain\ValueObject\BundleGroup;
use Phil\CommercePromotionsBundle\Domain\ValueObject\GiftOffer;
use Phil\CommercePromotionsBundle\Tests\Unit\Support\InMemoryProducts;
use Phil\CommercePromotionsBundle\Tests\Unit\Support\InMemoryPromotions;
use Phil\DddBundle\Domain\Exception\InvalidValue;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Clock\MockClock;

/**
 * Buy X, get Y and its gift lines capped by the stock, a fixed unit price, a share off with a maximum, and products on
 * sale left out.
 */
#[CoversClass(PromotionEvaluator::class)]
#[CoversClass(PromotionGifts::class)]
#[CoversClass(GiftOffer::class)]
#[CoversClass(Promotion::class)]
final class PromotionActionsTest extends TestCase
{
    private const array PRICES = ['BOOK' => 3_000, 'D6' => 1_000, 'D20' => 1_500, 'MAP' => 500];

    private InMemoryPromotions $promotions;

    private InMemoryProducts $products;

    private DateTimeImmutable $now;

    #[Override]
    protected function setUp(): void
    {
        $this->promotions = new InMemoryPromotions();
        $this->products = new InMemoryProducts();

        foreach (self::PRICES as $sku => $price) {
            $this->products->add(Product::create($sku, ProductKind::Physical, $sku, $this->cad($price), 'goods'));
        }

        $this->now = new DateTimeImmutable('2026-12-15T12:00:00Z');
    }

    public function testTwoRulebooksGiveADiceSet(): void
    {
        $this->promotions->add($this->dice());

        self::assertSame([['product:D6', -1_000]], $this->discounts(['BOOK' => 2, 'D6' => 1]));
        self::assertSame([], $this->owed(['BOOK' => 2, 'D6' => 1]));
    }

    public function testEachXBoughtGivesY(): void
    {
        $this->promotions->add($this->dice());

        self::assertSame([['product:D6', -2_000]], $this->discounts(['BOOK' => 5, 'D6' => 3]));
        self::assertSame([['dice', ['D6'], 2]], $this->owed(['BOOK' => 4]));
        self::assertSame([['dice', ['D6'], 1]], $this->owed(['BOOK' => 4, 'D6' => 1]));
    }

    public function testEachPromotionOwesItsGifts(): void
    {
        $this->promotions->add($this->dice());
        $this->promotions->add(Promotion::buyXGetY('maps', 'Maps', BundleGroup::of(['D20']), BundleGroup::of(['MAP']), Currency::of('CAD')));

        self::assertSame([['dice', ['D6'], 1], ['maps', ['MAP'], 2]], $this->owed(['BOOK' => 2, 'D20' => 2]));

        $this->promotions->add(Promotion::percentOff('tenth', 'Tenth', 100_000, Currency::of('CAD'))->when(skus: ['MAP']));
        self::assertSame([['dice', ['D6'], 1]], $this->owed(['BOOK' => 4, 'D6' => 1, 'MAP' => 2]));
    }

    public function testOnlyABuyXGetYOwesGifts(): void
    {
        $this->promotions->add(Promotion::bundlePrice('starter', 'Starter', [BundleGroup::of(['BOOK']), BundleGroup::of(['D6'], 2)], self::cad(3_000)));

        self::assertSame([], $this->owed(['BOOK' => 1]));
    }

    /**
     * A share of the units given is exact to the cent, on amounts too large for a share counted in floats.
     */
    public function testAShareOfTheUnitsGivenIsExact(): void
    {
        $this->promotions->add(Promotion::buyXGetY('dice', 'Dice', BundleGroup::of(['BOOK']), BundleGroup::of(['D6']), Currency::of('CAD'), 250_000));

        self::assertSame([['product:D6', -250_000_000]], $this->discounts(['BOOK' => 1, 'D6' => 1], ['D6' => 1_000_000_000]));
    }

    public function testFewerThanXGivesNothing(): void
    {
        $this->promotions->add($this->dice());

        self::assertSame([], $this->discounts(['BOOK' => 1, 'D6' => 1]));
        self::assertSame([], $this->owed(['BOOK' => 1]));
    }

    /**
     * The D20 and the D6 are both on the second list: the cheaper is given; Y of two splits over both lines.
     */
    public function testTheCheapestUnitsAreGivenFirst(): void
    {
        $this->promotions->add(Promotion::buyXGetY('dice', 'Dice', BundleGroup::of(['BOOK'], 2), BundleGroup::of(['D20', 'D6']), Currency::of('CAD')));
        self::assertSame([['product:D6', -1_000]], $this->discounts(['BOOK' => 2, 'D20' => 1, 'D6' => 1]));

        $this->promotions->add(Promotion::buyXGetY('dice', 'Dice', BundleGroup::of(['BOOK'], 2), BundleGroup::of(['D20', 'D6'], 2), Currency::of('CAD')));
        self::assertSame([['product:D20', -1_500], ['product:D6', -1_000]], $this->discounts(['BOOK' => 2, 'D20' => 2, 'D6' => 1]));
        self::assertSame([['dice', ['D20', 'D6'], 2]], $this->owed(['BOOK' => 2, 'MAP' => 1]));
    }

    public function testAShareOffTheUnitsGiven(): void
    {
        $this->promotions->add(Promotion::buyXGetY('dice', 'Dice', BundleGroup::of(['BOOK']), BundleGroup::of(['D6']), Currency::of('CAD'), 250_000));

        self::assertSame([['product:D6', -500]], $this->discounts(['BOOK' => 2, 'D6' => 3]));
    }

    public function testAnOrderGetsTheMaximumAtMost(): void
    {
        $this->promotions->add(Promotion::buyXGetY('dice', 'Dice', BundleGroup::of(['BOOK']), BundleGroup::of(['D6']), Currency::of('CAD'), maximumGifts: 2));

        self::assertSame([['product:D6', -2_000]], $this->discounts(['BOOK' => 3, 'D6' => 3]));
        self::assertSame([['dice', ['D6'], 1]], $this->owed(['BOOK' => 3, 'D6' => 1]));
        self::assertSame([], $this->owed(['BOOK' => 3, 'D6' => 2]));
    }

    public function testOwedGiftsFollowTheMinimumAndTheOtherPromotions(): void
    {
        $this->promotions->add($this->dice()->when(minimumSubtotal: $this->cad(7_000)));
        self::assertSame([], $this->owed(['BOOK' => 2]));
        self::assertSame([['dice', ['D6'], 1]], $this->owed(['BOOK' => 3]));

        $this->promotions->add($this->dice()->when(incompatibleWith: ['books']));
        $this->promotions->add(Promotion::percentOff('books', 'Books', 100_000, Currency::of('CAD'))->when(skus: ['BOOK']));
        self::assertSame([], $this->owed(['BOOK' => 2]));
        self::assertSame([['product:BOOK', -600]], $this->discounts(['BOOK' => 2, 'D6' => 1]));
    }

    /**
     * An exclusive promotion that applies leaves the gifts of those it sets aside; its own stay owed.
     */
    public function testAnExclusivePromotionKeepsItsOwnGiftsOnly(): void
    {
        $this->promotions->add($this->dice());
        $this->promotions->add(Promotion::percentOff('vip', 'VIP', 100_000, Currency::of('CAD'))->when(skus: ['MAP'], exclusive: true));
        self::assertSame([], $this->owed(['BOOK' => 2, 'MAP' => 1]));
        self::assertSame([['dice', ['D6'], 1]], $this->owed(['BOOK' => 2]));

        $this->promotions->add($this->dice()->when(exclusive: true));
        self::assertSame([['product:D6', -1_000]], $this->discounts(['BOOK' => 4, 'D6' => 1, 'MAP' => 1]));
        self::assertSame([['dice', ['D6'], 1]], $this->owed(['BOOK' => 4, 'D6' => 1, 'MAP' => 1]));
    }

    public function testABuyXGetYHasTwoListsApart(): void
    {
        $this->expectExceptionObject(InvalidValue::because('The product D6 is on both lists of the promotion dice.'));

        Promotion::buyXGetY('dice', 'Dice', BundleGroup::of(['BOOK', 'D6']), BundleGroup::of(['D20', 'D6']), Currency::of('CAD'));
    }

    public function testABuyXGetYGivesOneToAThousandUnits(): void
    {
        $cad = Currency::of('CAD');
        self::assertSame(1_000, Promotion::buyXGetY('a', 'A', BundleGroup::of(['BOOK']), BundleGroup::of(['D6']), $cad, maximumGifts: 1_000)->maximumGifts);
        self::assertSame(1, Promotion::buyXGetY('a', 'A', BundleGroup::of(['BOOK']), BundleGroup::of(['D6']), $cad, maximumGifts: 1)->maximumGifts);
        self::assertNull(Promotion::buyXGetY('a', 'A', BundleGroup::of(['BOOK']), BundleGroup::of(['D6']), $cad)->maximumGifts);

        foreach ([0, 1_001] as $maximum) {
            try {
                Promotion::buyXGetY('a', 'A', BundleGroup::of(['BOOK']), BundleGroup::of(['D6']), $cad, maximumGifts: $maximum);
                self::fail('A maximum of '.$maximum.' gifts is refused.');
            } catch (InvalidValue $invalidValue) {
                self::assertSame(\sprintf('A promotion gives 1 to 1000 units in an order; %d is not.', $maximum), $invalidValue->getMessage());
            }
        }

        foreach ([0, 1_000_001] as $share) {
            try {
                Promotion::buyXGetY('a', 'A', BundleGroup::of(['BOOK']), BundleGroup::of(['D6']), $cad, $share);
                self::fail('A share of '.$share.' is refused.');
            } catch (InvalidValue $invalidValue) {
                self::assertSame(\sprintf('A share off lies between 1 and 1000000 parts per million; %d does not.', $share), $invalidValue->getMessage());
            }
        }
    }

    public function testTheConditionsKeepTheMaximums(): void
    {
        $gifts = Promotion::buyXGetY('a', 'A', BundleGroup::of(['BOOK'], 3), BundleGroup::of(['D6'], 2), Currency::of('CAD'), 500_000, 4)->when(skus: ['BOOK', 'D6']);
        self::assertSame(4, $gifts->maximumGifts);
        self::assertSame(500_000, $gifts->partsPerMillion);
        self::assertSame(1_000_000, $this->dice()->partsPerMillion);
        self::assertSame([['skus' => ['BOOK'], 'quantity' => 3], ['skus' => ['D6'], 'quantity' => 2]], array_map(static fn (BundleGroup $group): array => $group->toArray(), $gifts->groups()));

        $capped = Promotion::percentOff('b', 'B', 200_000, Currency::of('CAD'), $this->cad(5_000))->when(excludesOnSale: true)->when(skus: ['BOOK']);
        self::assertTrue($capped->excludesOnSale);
        self::assertSame(5_000, $capped->maximumDiscount()?->minorUnits);
        self::assertNull(Promotion::percentOff('c', 'C', 200_000, Currency::of('CAD'))->maximumDiscount());
        self::assertFalse(Promotion::percentOff('c', 'C', 200_000, Currency::of('CAD'))->excludesOnSale);
    }

    public function testTheGiftsAreCappedByTheStock(): void
    {
        $this->promotions->add($this->dice());
        $order = $this->order(['BOOK' => 8, 'D6' => 1]);

        self::assertEquals([new GiftOffer('dice', 'D6', 3, 3)], $this->gifts()->offers($order));
        self::assertEquals([new GiftOffer('dice', 'D6', 3, 2)], $this->gifts($this->stock(['D6' => 3]))->offers($order));
        self::assertEquals([new GiftOffer('dice', 'D6', 3, 0)], $this->gifts($this->stock(['D6' => 1]))->offers($order));
        self::assertEquals([new GiftOffer('dice', 'D6', 3, 1)], $this->gifts($this->stock(['D6' => 9]), $this->stock(['D6' => 2]))->offers($order));
        self::assertEquals([new GiftOffer('dice', 'D6', 3, 3)], $this->gifts($this->stock(['D6' => 4]))->offers($order));
        self::assertEquals([new GiftOffer('dice', 'D6', 1, 1)], $this->gifts($this->stock(['D6' => 3]))->offers($this->order(['BOOK' => 2])));
        self::assertEquals([new GiftOffer('dice', 'D6', 1, 0)], $this->gifts($this->stock(['D6' => 0]))->offers($this->order(['BOOK' => 2])));
        self::assertEquals([new GiftOffer('dice', 'D6', 3, 0)], $this->gifts($this->stock(['D6' => 0]))->offers($order));
    }

    /**
     * The units the cart holds count whichever line comes first.
     */
    public function testTheStockCountsWhatTheCartHolds(): void
    {
        $this->promotions->add($this->dice());

        self::assertEquals([new GiftOffer('dice', 'D6', 3, 2)], $this->gifts($this->stock(['D6' => 3]))->offers($this->order(['D6' => 1, 'BOOK' => 8])));
    }

    public function testEachProductOfTheSecondListIsOfferedApart(): void
    {
        $this->promotions->add(Promotion::buyXGetY('dice', 'Dice', BundleGroup::of(['BOOK']), BundleGroup::of(['D20', 'D6']), Currency::of('CAD')));

        $offers = $this->gifts($this->stock(['D6' => 1, 'D20' => 5]))->offers($this->order(['BOOK' => 2, 'D20' => 1]));
        self::assertEquals([new GiftOffer('dice', 'D20', 1, 1), new GiftOffer('dice', 'D6', 1, 1)], $offers);
        self::assertSame([], $this->gifts()->offers($this->order(['D6' => 1])));
    }

    public function testAnOfferIsShortWhenTheStockGivesLess(): void
    {
        self::assertTrue(new GiftOffer('dice', 'D6', 3, 2)->isShort());
        self::assertFalse(new GiftOffer('dice', 'D6', 3, 3)->isShort());
    }

    public function testAFixedUnitPrice(): void
    {
        $this->promotions->add(Promotion::fixedUnitPrice('eight', 'Eight', $this->cad(800))->when(skus: ['D6', 'MAP']));

        self::assertSame([['product:D6', -600]], $this->discounts(['D6' => 3, 'MAP' => 2]));

        $this->promotions->add(Promotion::fixedUnitPrice('eight', 'Eight', $this->cad(0)));
        self::assertSame([['product:D6', -1_000], ['product:MAP', -500]], $this->discounts(['D6' => 1, 'MAP' => 1]));
    }

    /**
     * A fixed price comes after a share: it prices what the share left, and gives nothing on a line already cheaper.
     */
    public function testAFixedUnitPriceTakesWhatThePromotionsBeforeLeft(): void
    {
        $this->promotions->add(Promotion::percentOff('half', 'Half', 500_000, Currency::of('CAD'))->when(skus: ['BOOK']));
        $this->promotions->add(Promotion::fixedUnitPrice('flat', 'Flat', $this->cad(1_000))->when(after: ['half']));

        self::assertSame([['product:BOOK', -3_000], ['product:BOOK', -1_000], ['product:D20', -500]], $this->discounts(['BOOK' => 2, 'D20' => 1, 'MAP' => 1]));
    }

    public function testAFixedUnitPriceIsZeroOrMore(): void
    {
        $this->expectExceptionObject(InvalidValue::because('The unit price of the promotion flat is zero or more.'));

        Promotion::fixedUnitPrice('flat', 'Flat', $this->cad(-1));
    }

    /**
     * 20 % of 360.00 is 72.00: the maximum of 50.00 is spread over the lines in proportion to their subtotals.
     */
    public function testAShareOffStopsAtItsMaximum(): void
    {
        $this->promotions->add(Promotion::percentOff('fifth', 'Fifth', 200_000, Currency::of('CAD'), $this->cad(5_000)));

        self::assertSame([['product:BOOK', -4_167], ['product:D20', -833]], $this->discounts(['BOOK' => 10, 'D20' => 4]));
        self::assertSame([['product:BOOK', -5_000]], $this->discounts(['BOOK' => 9]));
        self::assertSame([['product:BOOK', -4_800]], $this->discounts(['BOOK' => 8]));
    }

    public function testAMaximumOfExactlyTheShareLeavesIt(): void
    {
        $this->promotions->add(Promotion::percentOff('fifth', 'Fifth', 200_000, Currency::of('CAD'), $this->cad(1_500)));

        self::assertSame([['product:BOOK', -600], ['product:D20', -900]], $this->discounts(['BOOK' => 1, 'D20' => 3]));
    }

    public function testAMaximumIsAboveZeroInTheCurrency(): void
    {
        foreach ([$this->cad(0), Money::of(5_000, Currency::of('USD'))] as $maximum) {
            try {
                Promotion::percentOff('fifth', 'Fifth', 200_000, Currency::of('CAD'), $maximum);
                self::fail('The maximum is refused.');
            } catch (InvalidValue $invalidValue) {
                self::assertSame('The maximum of the promotion fifth is above zero, in CAD.', $invalidValue->getMessage());
            }
        }
    }

    /**
     * The rulebook is sold below its base price: neither discounted, nor counted towards the gifts.
     */
    public function testProductsOnSaleAreLeftOut(): void
    {
        $this->promotions->add(Promotion::percentOff('tenth', 'Tenth', 100_000, Currency::of('CAD'))->when(excludesOnSale: true));

        self::assertSame([['product:D6', -100], ['product:MAP', -60]], $this->discounts(['BOOK' => 1, 'D6' => 1, 'MAP' => 1], ['BOOK' => 2_500, 'MAP' => 600]));
    }

    public function testABookOnSaleCountsTowardsNoGift(): void
    {
        $this->promotions->add($this->dice()->when(excludesOnSale: true));

        self::assertSame([], $this->discounts(['BOOK' => 2, 'D6' => 1], ['BOOK' => 2_999]));
        self::assertSame([], $this->owed(['BOOK' => 2], ['BOOK' => 2_999]));
        self::assertSame([['product:D6', -1_000]], $this->discounts(['BOOK' => 2, 'D6' => 1]));
        self::assertSame([], $this->discounts(['BOOK' => 2, 'D6' => 1], ['D6' => 999]));
    }

    public function testWithoutTheExclusionProductsOnSaleAreDiscounted(): void
    {
        $this->promotions->add(Promotion::percentOff('tenth', 'Tenth', 100_000, Currency::of('CAD')));

        self::assertSame([['product:BOOK', -250], ['product:GHOST', -100]], $this->discounts(['BOOK' => 1, 'GHOST' => 1], ['BOOK' => 2_500, 'GHOST' => 1_000]));
    }

    /**
     * A product the catalogue does not know, or prices in another currency, may be on sale: it is left out.
     */
    public function testAProductTheCatalogueCannotPriceIsLeftOut(): void
    {
        $this->promotions->add(Promotion::percentOff('tenth', 'Tenth', 100_000, Currency::of('CAD'))->when(excludesOnSale: true));
        $this->products->add(Product::create('USD', ProductKind::Physical, 'USD', Money::of(500, Currency::of('USD')), 'goods'));

        self::assertSame([['product:D6', -100]], $this->discounts(['GHOST' => 1, 'USD' => 1, 'D6' => 1], ['GHOST' => 1_000, 'USD' => 1_000]));
        self::assertSame([], new PromotionEvaluator($this->promotions)->evaluate($this->order(['D6' => 1]), $this->now));
    }

    private function dice(): Promotion
    {
        return Promotion::buyXGetY('dice', 'Dice', BundleGroup::of(['BOOK'], 2), BundleGroup::of(['D6']), Currency::of('CAD'));
    }

    /**
     * @param array<string, int> $lines  SKU → quantity
     * @param array<string, int> $prices SKU → unit price, when not its base price
     */
    private function order(array $lines, array $prices = []): Order
    {
        $order = Order::open('1', Currency::of('CAD'));

        foreach ($lines as $sku => $quantity) {
            $price = $this->cad($prices[$sku] ?? self::PRICES[$sku]);
            $order->add(Sellable::of(SellableReference::of('product', $sku), $sku, $price, 'goods'), $quantity, $price);
        }

        return $order;
    }

    /**
     * @param array<string, int> $lines
     * @param array<string, int> $prices
     *
     * @return list<array{string, int}>
     */
    private function discounts(array $lines, array $prices = []): array
    {
        $discounts = [];

        foreach ($this->evaluator()->evaluate($this->order($lines, $prices), $this->now) as $applied) {
            foreach ($applied['adjustments'] as $adjustment) {
                $discounts[] = [$adjustment->line?->value() ?? '', $adjustment->amount->minorUnits];
            }
        }

        return $discounts;
    }

    /**
     * @param array<string, int> $lines
     * @param array<string, int> $prices
     *
     * @return list<array{string, list<string>, int}>
     */
    private function owed(array $lines, array $prices = []): array
    {
        return array_map(static fn (array $owed): array => [$owed['promotion']->code, $owed['skus'], $owed['quantity']], $this->evaluator()->owedGifts($this->order($lines, $prices), $this->now));
    }

    private function evaluator(): PromotionEvaluator
    {
        return new PromotionEvaluator($this->promotions, products: $this->products);
    }

    private function gifts(SellableStock ...$stocks): PromotionGifts
    {
        return new PromotionGifts($this->evaluator(), $stocks, new MockClock($this->now));
    }

    /**
     * @param array<string, int> $units SKU → units in stock; another product is not tracked
     */
    private function stock(array $units): SellableStock
    {
        return new readonly class($units) implements SellableStock {
            /**
             * @param array<string, int> $units
             */
            public function __construct(private array $units)
            {
            }

            #[Override]
            public function covers(SellableReference $reference, int $quantity, Order $order): bool
            {
                return !isset($this->units[$reference->id]) || $quantity <= $this->units[$reference->id];
            }
        };
    }

    private function cad(int $minorUnits): Money
    {
        return Money::of($minorUnits, Currency::of('CAD'));
    }
}

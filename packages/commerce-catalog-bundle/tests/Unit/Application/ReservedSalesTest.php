<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Tests\Unit\Application;

use Phil\CommerceBundle\Domain\Channel\Offer;
use Phil\CommerceBundle\Domain\Channel\Visibility;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceCatalogBundle\Application\PriceRuleSellables;
use Phil\CommerceCatalogBundle\Application\ProductAccess;
use Phil\CommerceCatalogBundle\Application\ProductAvailability;
use Phil\CommerceCatalogBundle\Application\ReservedSales;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Audience;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Shopper;
use Phil\CommerceCatalogBundle\Tests\Unit\Support\InMemoryProducts;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(ProductAccess::class)]
#[CoversClass(ReservedSales::class)]
final class ReservedSalesTest extends TestCase
{
    public function testAProductOpenToAllIsOfferedAsItsChannelOffersIt(): void
    {
        $dice = $this->product('DICE');
        $dice->changeOffer(Offer::of(Visibility::Unlisted, false));

        $access = $this->access($dice);

        self::assertEquals(Offer::of(Visibility::Unlisted, false), $access->offerTo($dice, 'web', Shopper::guest()));
        self::assertTrue($access->admits($dice, Shopper::guest()));
        self::assertFalse($access->isReserved($dice));

        $dice->sellThrough(['store']);
        self::assertEquals(Offer::hidden(), $access->offerTo($dice, 'web', Shopper::guest()));
    }

    public function testAReservedProductIsHiddenFromTheOthersOrAnnouncedToThem(): void
    {
        $dice = $this->product('DICE');
        $dice->reserveFor(Audience::of(['club'], ['c-1']));

        $access = $this->access($dice);

        self::assertEquals(Offer::full(), $access->offerTo($dice, 'web', Shopper::of(null, ['club'])));
        self::assertEquals(Offer::full(), $access->offerTo($dice, 'web', Shopper::of('c-1')));
        self::assertEquals(Offer::hidden(), $access->offerTo($dice, 'web', Shopper::of('c-2', ['staff'])));
        self::assertTrue($access->admits($dice, Shopper::of('c-1')));
        self::assertFalse($access->admits($dice, Shopper::guest()));
        self::assertTrue($access->isReserved($dice));

        $dice->reserveFor(Audience::of(['club'], announced: true));
        self::assertEquals(Offer::of(Visibility::Listed, false), $access->offerTo($dice, 'web', Shopper::guest()));
        self::assertEquals(Offer::full(), $access->offerTo($dice, 'web', Shopper::guest()->joining(['club'])));
    }

    public function testAVariantIsReservedByItsFamilyAsWell(): void
    {
        $shirt = $this->product('SHIRT');
        $shirt->defineAxes(['size']);

        $medium = Product::variant($shirt, 'SHIRT-M', ['size' => 'M']);
        $shirt->reserveFor(Audience::of(['club']));
        $access = $this->access($shirt, $medium);

        self::assertTrue($access->isReserved($medium));
        self::assertEquals(Offer::hidden(), $access->offerTo($medium, 'web', Shopper::of(null, ['press'])));
        self::assertFalse($access->admits($medium, Shopper::of(null, ['press'])));

        $medium->reserveFor(Audience::of(['press']));
        self::assertEquals(Offer::hidden(), $access->offerTo($medium, 'web', Shopper::of(null, ['press'])));
        self::assertEquals(Offer::hidden(), $access->offerTo($medium, 'web', Shopper::of(null, ['club'])));
        self::assertFalse($access->admits($medium, Shopper::of(null, ['club'])));
        self::assertEquals(Offer::full(), $access->offerTo($medium, 'web', Shopper::of(null, ['club', 'press'])));
        self::assertTrue($access->admits($medium, Shopper::of(null, ['club', 'press'])));

        self::assertFalse($this->access($medium)->isReserved(Product::variant($shirt, 'SHIRT-L', ['size' => 'L'])));
    }

    public function testAVariantIsReservedByItsSubFamilyAsWell(): void
    {
        $tee = $this->product('TEE');
        $tee->defineAxes(['colour', 'size'], ['colour']);

        $black = Product::subFamily($tee, 'TEE-BLACK', ['colour' => 'black']);
        $medium = Product::variant($tee, 'TEE-BLACK-M', ['colour' => 'black', 'size' => 'M'], subFamily: $black);
        $white = Product::subFamily($tee, 'TEE-WHITE', ['colour' => 'white']);
        $other = Product::variant($tee, 'TEE-WHITE-M', ['colour' => 'white', 'size' => 'M'], subFamily: $white);
        $black->reserveFor(Audience::of(['club']));

        $products = new InMemoryProducts($tee, $black, $medium, $white, $other);
        $access = new ProductAccess(new ProductAvailability($products), $products);

        self::assertTrue($access->isReserved($medium));
        self::assertEquals(Offer::hidden(), $access->offerTo($medium, 'web', Shopper::guest()));
        self::assertFalse($access->admits($medium, Shopper::guest()));
        self::assertFalse(new ReservedSales($products, $access)->covers(SellableReference::of('product', 'TEE-BLACK-M'), 1, Order::open('1', Currency::of('CAD'))));
        self::assertEquals(Offer::full(), $access->offerTo($medium, 'web', Shopper::of(null, ['club'])));
        self::assertFalse($access->isReserved($other));

        $tee->reserveFor(Audience::of(['press']));
        self::assertFalse($access->admits($medium, Shopper::of(null, ['club'])));
        self::assertFalse($access->admits($medium, Shopper::of(null, ['press'])));
        self::assertTrue($access->admits($medium, Shopper::of(null, ['club', 'press'])));
    }

    public function testTheCartKeepsAReservedLineOnlyForItsAudience(): void
    {
        $dice = $this->product('DICE');
        $dice->reserveFor(Audience::of(['club'], ['c-1'], true));

        $open = $this->product('OPEN');
        $products = new InMemoryProducts($dice, $open);
        $sales = new ReservedSales($products, new ProductAccess(new ProductAvailability($products), $products));
        $order = Order::open('1', Currency::of('CAD'));
        $reference = SellableReference::of('product', 'DICE');

        self::assertFalse($sales->covers($reference, 1, $order));
        self::assertFalse($sales->covers(SellableReference::of(PriceRuleSellables::PAY_WHAT_YOU_WANT, 'DICE'), 1, $order));
        self::assertTrue($sales->covers(SellableReference::of('product', 'OPEN'), 1, $order));
        self::assertTrue($sales->covers(SellableReference::of('product', 'NONE'), 1, $order));
        self::assertTrue($sales->covers(SellableReference::of('ticket', 'DICE'), 1, $order));

        $order->changeCustomerGroup('club');
        self::assertTrue($sales->covers($reference, 1, $order));

        $order->changeCustomerGroup('press');
        $order->assignCustomer('c-1');
        self::assertTrue($sales->covers($reference, 1, $order));
        self::assertTrue($sales->covers(SellableReference::of(PriceRuleSellables::COMMUNITY_COPY, 'DICE'), 1, $order));
    }

    private function access(Product ...$products): ProductAccess
    {
        $repository = new InMemoryProducts(...$products);

        return new ProductAccess(new ProductAvailability($repository), $repository);
    }

    private function product(string $sku): Product
    {
        return Product::create($sku, ProductKind::Physical, $sku, Money::of(1_000, Currency::of('CAD')), 'goods');
    }
}

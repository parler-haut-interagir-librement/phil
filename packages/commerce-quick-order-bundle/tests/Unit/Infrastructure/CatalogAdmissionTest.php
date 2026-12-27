<?php

declare(strict_types=1);

namespace Phil\CommerceQuickOrderBundle\Tests\Unit\Infrastructure;

use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceCatalogBundle\Application\ProductAccess;
use Phil\CommerceCatalogBundle\Application\ProductAvailability;
use Phil\CommerceCatalogBundle\Application\ReservedSales;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Audience;
use Phil\CommerceQuickOrderBundle\Infrastructure\Catalog\CatalogAdmission;
use Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture\Catalogue;
use Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture\Products;
use Phil\CommerceQuickOrderBundle\Tests\Unit\Fixture\Shop;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(CatalogAdmission::class)]
final class CatalogAdmissionTest extends TestCase
{
    public function testAReservedProductAdmitsItsCustomersAndItsGroups(): void
    {
        $products = new Products();
        $product = Product::create('CLUB', ProductKind::Physical, 'Club', Catalogue::price(), 'goods');
        $product->reserveFor(Audience::of(['club'], ['ann']));

        $products->add($product);
        $products->add(Product::create('OPEN', ProductKind::Physical, 'Open', Catalogue::price(), 'goods'));

        $admission = new CatalogAdmission(new ReservedSales($products, new ProductAccess(new ProductAvailability($products), $products)));
        $reserved = SellableReference::of('product', 'CLUB');

        $guest = Shop::cart();
        self::assertFalse($admission->admits($reserved, $guest));
        self::assertTrue($admission->admits(SellableReference::of('product', 'OPEN'), $guest));

        $ann = Shop::cart();
        $ann->assignCustomer('ann');
        self::assertTrue($admission->admits($reserved, $ann));

        $other = Shop::cart();
        $other->assignCustomer('Ann');
        self::assertFalse($admission->admits($reserved, $other));

        $member = Shop::cart();
        $member->changeCustomerGroup('club');
        self::assertTrue($admission->admits($reserved, $member));
    }

    public function testWithoutTheCatalogueNothingIsReserved(): void
    {
        self::assertTrue(new CatalogAdmission(null)->admits(SellableReference::of('ticket', 'T-1'), Shop::cart()));
    }
}

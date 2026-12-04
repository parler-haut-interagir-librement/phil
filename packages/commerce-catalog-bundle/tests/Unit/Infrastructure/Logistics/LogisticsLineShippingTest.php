<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Tests\Unit\Infrastructure\Logistics;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\ValueObject\OrderLine;
use Phil\CommerceBundle\Domain\ValueObject\Sellable;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Infrastructure\Logistics\LogisticsLineShipping;
use Phil\CommerceCatalogBundle\Tests\Unit\Support\InMemoryProducts;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(LogisticsLineShipping::class)]
final class LogisticsLineShippingTest extends TestCase
{
    public function testOnlyAPhysicalProductShips(): void
    {
        $price = Money::of(2_000, Currency::of('CAD'));
        $shipping = new LogisticsLineShipping(new InMemoryProducts(
            Product::create('GAME', ProductKind::Physical, 'Game', $price, 'goods'),
            Product::create('PDF', ProductKind::Digital, 'Rules', $price, 'goods'),
            Product::create('PAINTING', ProductKind::Service, 'Painting workshop', $price, 'services'),
        ));

        self::assertSame(
            ['GAME' => true, 'PDF' => false, 'PAINTING' => false, 'GONE' => true],
            array_map(fn (string $sku): bool => $shipping->ships($this->line('product', $sku)), ['GAME' => 'GAME', 'PDF' => 'PDF', 'PAINTING' => 'PAINTING', 'GONE' => 'GONE']),
        );
        self::assertTrue($shipping->ships($this->line('offer', 'PDF')));
    }

    private function line(string $type, string $id): OrderLine
    {
        $price = Money::of(2_000, Currency::of('CAD'));
        $order = Order::open('1', Currency::of('CAD'));
        $order->add(Sellable::of(SellableReference::of($type, $id), $id, $price, 'goods'), 1, $price);

        return $order->lines()[0];
    }
}

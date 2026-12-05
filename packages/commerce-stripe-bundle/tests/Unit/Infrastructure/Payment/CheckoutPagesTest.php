<?php

declare(strict_types=1);

namespace Phil\CommerceStripeBundle\Tests\Unit\Infrastructure\Payment;

use InvalidArgumentException;
use Phil\CommerceStripeBundle\Infrastructure\Payment\CheckoutPages;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

#[CoversClass(CheckoutPages::class)]
final class CheckoutPagesTest extends TestCase
{
    public function testThePagesOfAnOrder(): void
    {
        $pages = new CheckoutPages('https://shop.example/orders/{order}/paid?session={CHECKOUT_SESSION_ID}', 'https://shop.example/orders/{order}', 'Order {order} at the shop');

        self::assertSame('https://shop.example/orders/A%2F1%20B/paid?session={CHECKOUT_SESSION_ID}', $pages->successUrlFor('A/1 B'));
        self::assertSame('https://shop.example/orders/A%2F1%20B', $pages->cancelUrlFor('A/1 B'));
        self::assertSame('Order A/1 B at the shop', $pages->productNameFor('A/1 B'));
    }

    public function testTheDefaultName(): void
    {
        self::assertSame('Order 1001', new CheckoutPages('https://shop.example/paid', 'https://shop.example/cart')->productNameFor('1001'));
    }

    #[DataProvider('refusedAddresses')]
    public function testARefusedAddress(string $success, string $cancel): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('A page of Stripe Checkout sends the buyer back to an absolute https address.');

        new CheckoutPages($success, $cancel);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function refusedAddresses(): iterable
    {
        yield 'a relative success page' => ['/paid', 'https://shop.example/cart'];
        yield 'a relative cancel page' => ['https://shop.example/paid', '/cart'];
        yield 'plain http' => ['http://shop.example/paid', 'https://shop.example/cart'];
        yield 'plain http to cancel' => ['https://shop.example/paid', 'http://shop.example/cart'];
        yield 'an IP address' => ['https://192.0.2.1/paid', 'https://shop.example/cart'];
        yield 'a space' => ['https://shop.example/paid now', 'https://shop.example/cart'];
        yield 'a line break' => ["https://shop.example/paid\n", 'https://shop.example/cart'];
    }

    #[DataProvider('refusedNames')]
    public function testARefusedName(string $name): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessageIsOrContains('The name a Checkout page shows is 1 to 200 printable characters.');

        new CheckoutPages('https://shop.example/paid', 'https://shop.example/cart', $name);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function refusedNames(): iterable
    {
        yield 'empty' => [''];
        yield 'a line break' => ["Order\n{order}"];
        yield 'a line break at the end' => ["Order {order}\n"];
        yield 'too long' => [str_repeat('é', 201)];
        yield 'not UTF-8' => ["Order \xff"];
    }

    public function testTheLongestName(): void
    {
        self::assertSame(str_repeat('é', 200), new CheckoutPages('https://shop.example/paid', 'https://shop.example/cart', str_repeat('é', 200))->productNameFor('1'));
    }
}

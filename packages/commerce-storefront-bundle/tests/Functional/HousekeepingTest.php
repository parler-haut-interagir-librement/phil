<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Functional;

use DateTimeImmutable;
use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceStorefrontBundle\Application\CartSweeper;
use Phil\CommerceStorefrontBundle\Application\GuestDetailsRetention;
use Phil\CommerceStorefrontBundle\Domain\Model\Cart;
use Phil\CommerceStorefrontBundle\Domain\Model\Checkout;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\EmailAddress;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\ShippingAddress;
use Phil\CommerceStorefrontBundle\Infrastructure\Console\SweepCartsCommand;
use Phil\Money\Currency;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * The daily housekeeping: an idle cart never taken to checkout loses its token and its order is cancelled; a cart at
 * checkout, and a recent one, stay; the details of a placement older than the retention are forgotten.
 */
#[CoversClass(SweepCartsCommand::class)]
#[CoversClass(CartSweeper::class)]
#[CoversClass(GuestDetailsRetention::class)]
final class HousekeepingTest extends StorefrontTestCase
{
    public function testIdleCartsGoAndOldDetailsAreForgotten(): void
    {
        $entityManager = $this->entityManager();
        $long = new DateTimeImmutable('-31 days');
        $recent = new DateTimeImmutable('-29 days');

        foreach (['IDLE' => [$long, false], 'RECENT' => [$recent, false], 'AT-CHECKOUT' => [$long, true]] as $number => [$at, $checkout]) {
            $order = Order::open($number, Currency::of('CAD'));
            $order->changeChannel('web');
            $entityManager->persist($order);
            $cart = Cart::open(hash('sha256', $number), $number, 'web', $at);

            if ($checkout) {
                $cart->startCheckout($at);
            }

            $entityManager->persist($cart);
        }

        $old = Checkout::start('OLD', new DateTimeImmutable('-400 days'));
        $old->describe(EmailAddress::of('old@example.com'), ShippingAddress::of('Old', '1 Road', null, 'Laval', 'QC', null, 'CA'), false);
        $old->place('old-key-0123456789', 'offline', new DateTimeImmutable('-366 days'));

        $young = Checkout::start('YOUNG', new DateTimeImmutable('-10 days'));
        $young->describe(EmailAddress::of('young@example.com'), ShippingAddress::of('Young', '1 Road', null, 'Laval', 'QC', null, 'CA'), false);
        $young->place('young-key-0123456789', 'offline', new DateTimeImmutable('-10 days'));

        $entityManager->persist($old);
        $entityManager->persist($young);
        $entityManager->flush();
        $entityManager->clear();

        $application = new Application($this->client->getKernel());
        $tester = new CommandTester($application->find('phil:storefront:sweep'));
        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('1 idle carts let go, 1 checkouts forgotten.', $tester->getDisplay());

        $this->entityManager()->clear();
        self::assertNull($this->entityManager()->find(Cart::class, hash('sha256', 'IDLE')));
        self::assertSame(OrderState::Cancelled, $this->entityManager()->find(Order::class, 'IDLE')?->state());
        self::assertInstanceOf(Cart::class, $this->entityManager()->find(Cart::class, hash('sha256', 'RECENT')));
        self::assertInstanceOf(Cart::class, $this->entityManager()->find(Cart::class, hash('sha256', 'AT-CHECKOUT')));
        self::assertSame(OrderState::Cart, $this->entityManager()->find(Order::class, 'RECENT')?->state());

        $forgotten = $this->entityManager()->find(Checkout::class, 'OLD');
        self::assertInstanceOf(Checkout::class, $forgotten);
        self::assertNull($forgotten->email());
        self::assertNull($forgotten->address());
        self::assertNotNull($forgotten->forgottenAt());
        self::assertSame('young@example.com', $this->entityManager()->find(Checkout::class, 'YOUNG')?->email()?->value);

        self::assertSame(0, $tester->execute([]));
        self::assertStringContainsString('0 idle carts let go, 0 checkouts forgotten.', $tester->getDisplay());
    }
}

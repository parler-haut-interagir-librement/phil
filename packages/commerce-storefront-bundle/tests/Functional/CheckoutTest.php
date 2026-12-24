<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Functional;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceStorefrontBundle\Application\CheckoutFlow;
use Phil\CommerceStorefrontBundle\Application\ConfiguredTaxZones;
use Phil\CommerceStorefrontBundle\Domain\Model\Cart;
use Phil\CommerceStorefrontBundle\Domain\Model\Checkout;
use Phil\CommerceStorefrontBundle\Infrastructure\Doctrine\DoctrineCheckoutRepository;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\CheckoutController;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestAccounts;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestDelivery;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestGateway;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Checkout as a guest, step by step in plain forms: the details copied into the checkout only, the tax zone of the
 * address, the delivery, the placement once per idempotency key, the payment handed to the processor, and a
 * confirmation that tracks nothing.
 */
#[CoversClass(CheckoutController::class)]
#[CoversClass(CheckoutFlow::class)]
#[CoversClass(ConfiguredTaxZones::class)]
#[CoversClass(DoctrineCheckoutRepository::class)]
final class CheckoutTest extends StorefrontTestCase
{
    public function testAnEmptyCartGoesToNoCheckout(): void
    {
        $this->client->request('GET', '/shop/checkout');
        self::assertResponseRedirects('/shop/cart', 303);

        $this->client->request('GET', '/shop/checkout/review');
        self::assertResponseRedirects('/shop/checkout', 303);

        $this->client->request('GET', '/shop/checkout/complete');
        self::assertResponseRedirects('/shop/cart', 303);
    }

    public function testAGuestWalksThroughCheckoutAndIsSentToTheProcessor(): void
    {
        $this->addToCart('DICE', 2);
        $page = $this->client->request('GET', '/shop/checkout');
        self::assertResponseIsSuccessful();
        self::assertSame('no-store, private', $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertCount(1, $page->filter('input[name=create_account]'));

        $this->giveDetails(['region' => 'ON']);
        self::assertResponseRedirects('/shop/checkout/delivery', 303);

        $checkout = $this->checkout();
        self::assertSame('buyer@example.com', $checkout->email()?->value);
        self::assertSame('CA', $checkout->address()?->country);
        self::assertFalse($checkout->wantsAccount());
        self::assertSame('ON', $this->order()->taxZone(), 'The address taxes the order in Ontario.');
        self::assertNotNull($this->cart()->checkoutStartedAt());

        $this->client->request('GET', '/shop/checkout/review');
        self::assertResponseRedirects('/shop/checkout/delivery', 303, 'No review before the delivery is chosen.');

        $page = $this->client->request('GET', '/shop/checkout/delivery');
        self::assertSame(['post', 'pickup'], $page->filter('input[name=method]')->each(static fn (Crawler $node): string => (string) $node->attr('value')));
        $this->client->request('POST', '/shop/checkout/delivery', ['_token' => $this->token($page), 'method' => 'drone']);
        self::assertResponseStatusCodeSame(422);
        $this->client->request('POST', '/shop/checkout/delivery', ['_token' => $this->token($page), 'method' => 'pickup']);
        self::assertResponseRedirects('/shop/checkout/review', 303);

        $page = $this->client->request('GET', '/shop/checkout/review');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('HST', $page->filter('.phil-storefront__totals')->text());
        self::assertStringContainsString('buyer@example.com', $page->text());
        $key = (string) $page->filter('input[name=idempotency_key]')->attr('value');
        $form = $this->placement($page, 'redirect');

        $this->client->request('POST', '/shop/checkout/place', $form);
        self::assertResponseStatusCodeSame(303);
        self::assertStringStartsWith('https://pay.example/', (string) $this->client->getResponse()->headers->get('Location'));

        $order = $this->order();
        self::assertSame(OrderState::Placed, $order->state());
        self::assertNull($order->customer(), 'No customer is made of a guest.');
        self::assertSame('pickup', $order->deliveryMethod());
        self::assertSame([], TestAccounts::$registered);
        self::assertTrue($this->checkout()->isPlacedUnder($key));
        self::assertSame('redirect', $this->checkout()->paymentMethod());

        $this->client->request('POST', '/shop/checkout/place', $form);
        self::assertResponseRedirects('/shop/checkout/complete', 303, 'The same submission again places nothing.');
        self::assertSame(1, TestGateway::$started);

        $this->client->request('POST', '/shop/checkout/place', [...$form, 'idempotency_key' => str_repeat('b', 32)]);
        self::assertResponseStatusCodeSame(422, 'Another key on a placed order is refused.');

        $page = $this->client->request('GET', '/shop/checkout/complete');
        self::assertResponseIsSuccessful();
        self::assertStringContainsString($order->number, $page->filter('main')->text());
        self::assertCount(0, $page->filter('script'), 'The confirmation loads no script.');
        self::assertCount(0, $page->filter('img'));

        $this->client->request('GET', '/shop/checkout');
        self::assertResponseRedirects('/shop/cart', 303, 'A placed order is no longer a cart.');
    }

    public function testWithoutDeliveryChoiceTheReviewFollowsTheDetails(): void
    {
        TestDelivery::$enabled = false;
        $this->addToCart('MAP');
        $this->giveDetails();
        self::assertResponseRedirects('/shop/checkout/review', 303);
        $this->client->request('GET', '/shop/checkout/delivery');
        self::assertResponseRedirects('/shop/checkout/review', 303);

        $page = $this->client->request('GET', '/shop/checkout/review');
        self::assertStringContainsString('QST', $page->filter('.phil-storefront__totals')->text());
        $this->client->request('POST', '/shop/checkout/place', $this->placement($page, 'inline'));
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'waits for its payment');
    }

    public function testAnOfflinePaymentGoesStraightToTheConfirmation(): void
    {
        TestDelivery::$enabled = false;
        $this->addToCart('MAP');
        $this->giveDetails();
        $page = $this->client->request('GET', '/shop/checkout/review');
        $this->client->request('POST', '/shop/checkout/place', $this->placement($page, 'offline'));
        self::assertResponseRedirects('/shop/checkout/complete', 303);
    }

    public function testInvalidDetailsAreShownAgain(): void
    {
        $this->addToCart('MAP');
        $this->giveDetails(['email' => 'not an address', 'country' => 'Canada']);

        self::assertResponseStatusCodeSame(422);
        self::assertSelectorExists('.phil-storefront__error');
        self::assertSame('Ada Lovelace', $this->client->getCrawler()->filter('input[name=name]')->attr('value'));
        self::assertNull($this->entityManager()->find(Checkout::class, $this->cart()->orderNumber));
    }

    public function testTheDetailsAreShownAgainToChangeThem(): void
    {
        $this->addToCart('MAP');
        $this->giveDetails();
        $page = $this->client->request('GET', '/shop/checkout');

        self::assertSame('buyer@example.com', $page->filter('input[name=email]')->attr('value'));
        self::assertSame('CA', $page->filter('input[name=country]')->attr('value'));
    }

    public function testABuyerWhoAsksForAnAccountGetsACustomerRecord(): void
    {
        TestDelivery::$enabled = false;
        $this->addToCart('MAP');
        $this->giveDetails(['create_account' => '1']);
        self::assertTrue($this->checkout()->wantsAccount());

        $page = $this->client->request('GET', '/shop/checkout/review');
        $this->client->request('POST', '/shop/checkout/place', $this->placement($page, 'offline'));

        self::assertSame(['buyer@example.com'], TestAccounts::$registered);
        self::assertSame('customer-new-1', $this->order()->customer());
    }

    public function testASignedInBuyerOrdersAsTheirCustomer(): void
    {
        TestDelivery::$enabled = false;
        $this->client->setServerParameter('PHP_AUTH_USER', 'ada');
        $this->client->setServerParameter('PHP_AUTH_PW', 'ada');
        $this->addToCart('MAP');
        $page = $this->client->request('GET', '/shop/checkout');
        self::assertCount(0, $page->filter('input[name=create_account]'), 'A customer is not offered an account.');
        $this->giveDetails(['create_account' => '1']);
        $page = $this->client->request('GET', '/shop/checkout/review');
        $this->client->request('POST', '/shop/checkout/place', $this->placement($page, 'offline'));

        self::assertSame('customer-ada', $this->order()->customer());
        self::assertSame([], TestAccounts::$registered);
    }

    public function testAPlacementIsRefusedWithoutItsTokenOrWithAMethodTheStoreDoesNotTake(): void
    {
        TestDelivery::$enabled = false;
        $this->addToCart('MAP');
        $this->giveDetails();
        $page = $this->client->request('GET', '/shop/checkout/review');
        $form = $this->placement($page, 'offline');

        $this->client->request('POST', '/shop/checkout/place', array_diff_key($form, ['_token' => true]));
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/shop/checkout/place', [...$form, 'payment_method' => 'bitcoin']);
        self::assertResponseStatusCodeSame(422);
        $this->client->request('POST', '/shop/checkout/place', [...$form, 'idempotency_key' => 'short']);
        self::assertResponseStatusCodeSame(422);
        self::assertSame(OrderState::Cart, $this->order()->state());
    }

    public function testADeliveryNoLongerOfferedGoesBackToItsStep(): void
    {
        $page = $this->reviewWithDelivery('post');
        TestDelivery::$withdrawn = ['post'];

        $this->client->request('POST', '/shop/checkout/place', $this->placement($page, 'offline'));
        self::assertResponseRedirects('/shop/checkout/delivery', 303);
        self::assertSame(OrderState::Cart, $this->order()->state());

        $this->client->request('GET', '/shop/checkout/review');
        self::assertResponseRedirects('/shop/checkout/delivery', 303);

        $page = $this->client->request('GET', '/shop/checkout/delivery');
        self::assertSelectorTextContains('[role=alert]', 'no longer offered');
        self::assertCount(0, $page->filter('input[checked]'));
        $this->client->request('POST', '/shop/checkout/delivery', ['_token' => $this->token($page), 'method' => 'pickup']);
        $page = $this->client->request('GET', '/shop/checkout/review');
        $this->client->request('POST', '/shop/checkout/place', $this->placement($page, 'offline'));
        self::assertResponseRedirects('/shop/checkout/complete', 303);
        self::assertSame('pickup', $this->order()->deliveryMethod());
    }

    public function testADeliveryNoLongerOfferedWhenNoneIsLeftSaysSo(): void
    {
        $page = $this->reviewWithDelivery('post');
        self::assertCount(0, $this->client->request('GET', '/shop/checkout/delivery')->filter('[role=alert]'));
        TestDelivery::$enabled = false;

        $this->client->request('POST', '/shop/checkout/place', $this->placement($page, 'offline'));
        self::assertResponseRedirects('/shop/checkout/delivery', 303);
        self::assertSame(OrderState::Cart, $this->order()->state());

        $page = $this->client->request('GET', '/shop/checkout/delivery');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('main', 'No delivery method serves this order');
        self::assertCount(0, $page->filter('main form'));
        self::assertCount(1, $page->filter('main a[href="/shop/checkout"]'));
    }

    public function testAnOrderChangedInAnotherTabIsReviewedAgainInsteadOfPlaced(): void
    {
        TestDelivery::$enabled = false;
        $this->addToCart('MAP');
        $this->giveDetails();
        $stale = $this->client->request('GET', '/shop/checkout/review');
        self::assertCount(0, $stale->filter('[role=alert]'));
        $this->addToCart('DICE');

        $this->client->request('POST', '/shop/checkout/place', $this->placement($stale, 'redirect'));
        self::assertResponseRedirects('/shop/checkout/review?changed=1', 303);
        self::assertSame(OrderState::Cart, $this->order()->state());
        self::assertSame(0, TestGateway::$started);

        $page = $this->client->followRedirect();
        self::assertSelectorTextContains('[role=alert]', 'Your order changed since you reviewed it');
        $this->giveDetails(['line1' => '2 Main Street']);
        $this->client->request('POST', '/shop/checkout/place', $this->placement($page, 'redirect'));
        self::assertResponseRedirects('/shop/checkout/review?changed=1', 303, 'Another address is another order to review.');

        $form = $this->placement($this->client->followRedirect(), 'redirect');
        $this->client->request('POST', '/shop/checkout/place', array_diff_key($form, ['reviewed' => true]));
        self::assertResponseRedirects('/shop/checkout/review?changed=1', 303, 'A form that does not say what it showed places nothing.');

        $this->client->request('POST', '/shop/checkout/place', $form);
        self::assertSame(OrderState::Placed, $this->order()->state());
        self::assertSame(1, TestGateway::$started);

        $this->client->request('POST', '/shop/checkout/place', [...$form, 'reviewed' => 'stale']);
        self::assertResponseRedirects('/shop/checkout/complete', 303, 'The same submission again is that placement.');
    }

    private function reviewWithDelivery(string $method): Crawler
    {
        $this->addToCart('MAP');
        $this->giveDetails();
        $page = $this->client->request('GET', '/shop/checkout/delivery');
        $this->client->request('POST', '/shop/checkout/delivery', ['_token' => $this->token($page), 'method' => $method]);

        return $this->client->request('GET', '/shop/checkout/review');
    }

    private function cart(): Cart
    {
        $this->entityManager()->clear();
        $token = (string) $this->client->getCookieJar()->get('phil_cart')?->getValue();
        $cart = $this->entityManager()->find(Cart::class, hash('sha256', $token));
        self::assertInstanceOf(Cart::class, $cart);

        return $cart;
    }

    private function order(): Order
    {
        $order = $this->entityManager()->find(Order::class, $this->cart()->orderNumber);
        self::assertInstanceOf(Order::class, $order);

        return $order;
    }

    private function checkout(): Checkout
    {
        $checkout = $this->entityManager()->find(Checkout::class, $this->cart()->orderNumber);
        self::assertInstanceOf(Checkout::class, $checkout);

        return $checkout;
    }
}

<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Functional;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceBundle\Domain\Model\Payment;
use Phil\CommerceBundle\Domain\Order\OrderState;
use Phil\CommerceBundle\Domain\ValueObject\CartIssue;
use Phil\CommerceBundle\Domain\ValueObject\SellableReference;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceStorefrontBundle\Application\PaymentRetries;
use Phil\CommerceStorefrontBundle\Domain\Model\Cart;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\CheckoutController;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\PaymentRetryController;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestDelivery;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestGateway;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;

/**
 * Paying again, through the pages: a payment that fails to start leaves the order placed, the confirmation offers a
 * payment link, the link's page shows the order and nothing of the buyer, and a link replaced, used or unknown opens
 * the same closed page. The review shows the issues the core keeps on the cart and lets the buyer accept new prices.
 */
#[CoversClass(CheckoutController::class)]
#[CoversClass(PaymentRetryController::class)]
#[CoversClass(PaymentRetries::class)]
final class PaymentRetryTest extends StorefrontTestCase
{
    public function testAPaymentThatFailsToStartIsPaidAgainThroughALink(): void
    {
        $page = $this->review();
        self::assertSame(['redirect', 'inline', 'offline', 'failing'], $page->filter('input[name=payment_method]')->each(static fn (Crawler $node): string => (string) $node->attr('value')), 'A method no gateway takes is not offered.');

        $this->place($page, 'failing');
        self::assertResponseRedirects('/shop/checkout/complete', 303, 'A processor out of reach leaves the order placed.');
        self::assertSame(OrderState::Placed, $this->order()->state());

        $page = $this->client->request('GET', '/shop/checkout/complete');
        self::assertCount(1, $page->filter('form[action="/shop/checkout/pay-again"]'));
        $this->client->request('POST', '/shop/checkout/pay-again', ['_token' => $this->token($page)]);
        self::assertSame(303, $this->client->getResponse()->getStatusCode());
        $first = (string) $this->client->getResponse()->headers->get('Location');
        self::assertMatchesRegularExpression('#^/shop/pay\?token=[\w-]+$#', $first);

        $this->client->request('POST', '/shop/checkout/pay-again', ['_token' => $this->token($page)]);
        $second = (string) $this->client->getResponse()->headers->get('Location');
        self::assertNotSame($first, $second);

        $this->client->request('GET', $first);
        self::assertResponseStatusCodeSame(404, 'A link replaced by a newer one opens nothing.');
        self::assertSelectorTextContains('main', 'opens no order to pay');
        self::assertResponseHeaderSame('Referrer-Policy', 'no-referrer');

        $page = $this->client->request('GET', $second);
        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('Referrer-Policy', 'no-referrer');
        self::assertSame('no-store, private', $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertStringContainsString($this->order()->number, $page->filter('main')->text());
        self::assertStringNotContainsString('buyer@example.com', $page->text(), 'The link shows nothing of the buyer.');
        self::assertStringNotContainsString('Main Street', $page->text());

        $form = ['_token' => $this->token($page), 'token' => (string) $page->filter('input[name=token]')->attr('value')];
        $this->client->request('POST', '/shop/pay', [...$form, 'payment_method' => 'failing']);
        self::assertResponseStatusCodeSame(422);
        self::assertSelectorTextContains('main', 'could not start');
        $this->client->request('POST', '/shop/pay', [...$form, 'payment_method' => 'withdrawn']);
        self::assertResponseStatusCodeSame(422, 'A method the store does not offer is refused.');

        $this->client->request('POST', '/shop/pay', [...$form, 'payment_method' => 'redirect']);
        self::assertResponseStatusCodeSame(303);
        self::assertStringStartsWith('https://pay.example/', (string) $this->client->getResponse()->headers->get('Location'));
        self::assertSame(3, TestGateway::$started, 'The failed placement, the failed retry, then this one.');

        $this->client->request('GET', $second);
        self::assertResponseStatusCodeSame(404, 'A payment under way covers the order: the link opens nothing.');
        $page = $this->client->request('GET', '/shop/checkout/complete');
        self::assertCount(0, $page->filter('form[action="/shop/checkout/pay-again"]'));
        $this->client->request('POST', '/shop/checkout/pay-again', ['_token' => $this->token($page)]);
        self::assertResponseRedirects('/shop/checkout/complete', 303, 'An order that owes nothing gets no link.');
    }

    public function testAPaymentStartedInThePageOrOfflineFromALink(): void
    {
        $this->place($this->review(), 'failing');

        foreach (['inline' => 'waits for its payment', 'offline' => 'has started'] as $method => $said) {
            $page = $this->client->request('GET', '/shop/checkout/complete');
            $this->client->request('POST', '/shop/checkout/pay-again', ['_token' => $this->token($page)]);
            $page = $this->client->request('GET', (string) $this->client->getResponse()->headers->get('Location'));
            $this->client->request('POST', '/shop/pay', ['_token' => $this->token($page), 'token' => (string) $page->filter('input[name=token]')->attr('value'), 'payment_method' => $method]);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('main', $said);

            // The test processor sends no notification: the payment is given up, as when the buyer leaves.
            foreach ($this->entityManager()->getRepository(Payment::class)->findAll() as $payment) {
                $this->entityManager()->remove($payment);
            }

            $this->entityManager()->flush();
        }
    }

    public function testAnUnknownLinkOrAStaleFormChangesNothing(): void
    {
        $this->client->request('GET', '/shop/pay?token=nothing');
        self::assertResponseStatusCodeSame(404);
        $this->client->request('GET', '/shop/pay');
        self::assertResponseStatusCodeSame(404);

        $this->place($this->review(), 'failing');
        $page = $this->client->request('GET', '/shop/checkout/complete');
        $this->client->request('POST', '/shop/checkout/pay-again', ['_token' => 'stale']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/shop/checkout/pay-again', ['_token' => $this->token($page)]);
        $link = (string) $this->client->getResponse()->headers->get('Location');
        $page = $this->client->request('GET', $link);

        $this->client->request('POST', '/shop/pay', ['_token' => 'stale', 'token' => (string) $page->filter('input[name=token]')->attr('value'), 'payment_method' => 'redirect']);
        self::assertResponseStatusCodeSame(403);
        self::assertSame(1, TestGateway::$started, 'The failed placement only.');
    }

    public function testTheReviewShowsTheIssuesOfTheCartAndTheNewPricesAreAccepted(): void
    {
        $page = $this->review();
        $map = $this->entityManager()->find(Product::class, 'MAP');
        self::assertInstanceOf(Product::class, $map);
        $map->reprice(Money::of(700, Currency::of('CAD')));
        $this->entityManager()->flush();

        $this->place($page, 'offline');
        self::assertResponseRedirects('/shop/checkout/review', 303, 'A new price sends the buyer back to the review.');
        self::assertSame(OrderState::Cart, $this->order()->state());

        $page = $this->client->request('GET', '/shop/checkout/review');
        self::assertSelectorTextContains('[role=alert]', 'The price of Map is now');
        self::assertCount(1, $page->filter('form[action="/shop/checkout/acknowledge"]'));

        $this->client->request('POST', '/shop/checkout/acknowledge', ['_token' => 'stale']);
        self::assertResponseStatusCodeSame(403);
        $this->client->request('POST', '/shop/checkout/acknowledge', ['_token' => $this->token($page)]);
        self::assertResponseRedirects('/shop/checkout/review', 303);

        $page = $this->client->request('GET', '/shop/checkout/review');
        self::assertCount(0, $page->filter('[role=alert]'));
        $this->place($page, 'offline');
        self::assertResponseRedirects('/shop/checkout/complete', 303);
        self::assertSame(OrderState::Placed, $this->order()->state());

        $this->client->request('POST', '/shop/checkout/acknowledge', ['_token' => $this->token($page)]);
        self::assertResponseRedirects('/shop/cart', 303, 'A placed order has no cart to acknowledge.');
    }

    public function testALineNoLongerSoldSendsTheBuyerBackToTheCart(): void
    {
        $page = $this->review();
        $map = $this->entityManager()->find(Product::class, 'MAP');
        self::assertInstanceOf(Product::class, $map);
        $map->withdraw();
        $this->entityManager()->flush();

        $this->place($page, 'offline');
        $page = $this->client->request('GET', '/shop/checkout/review');
        self::assertSelectorTextContains('[role=alert]', 'Map is no longer sold');
        self::assertCount(1, $page->filter('[role=alert] a[href="/shop/cart"]'));
        self::assertCount(0, $page->filter('form[action="/shop/checkout/acknowledge"]'));
    }

    public function testAQuantityAboveTheLimitSendsTheBuyerBackToTheCart(): void
    {
        $this->review();
        $this->order()->raise(CartIssue::quantityAboveLimit(SellableReference::of('product', 'MAP')));
        $this->entityManager()->flush();

        $page = $this->client->request('GET', '/shop/checkout/review');
        self::assertSelectorTextContains('[role=alert]', 'Your cart holds more units of Map than one order can. Lower the quantity to go on.');
        self::assertCount(1, $page->filter('[role=alert] a[href="/shop/cart"]'));
    }

    private function review(): Crawler
    {
        TestDelivery::$enabled = false;
        $this->addToCart('MAP');
        $this->giveDetails();

        return $this->client->request('GET', '/shop/checkout/review');
    }

    private function place(Crawler $review, string $method): void
    {
        $this->client->request('POST', '/shop/checkout/place', $this->placement($review, $method));
    }

    private function order(): Order
    {
        $this->entityManager()->clear();
        $cart = $this->entityManager()->getRepository(Cart::class)->findOneBy([]);
        self::assertInstanceOf(Cart::class, $cart);
        $order = $this->entityManager()->find(Order::class, $cart->orderNumber);
        self::assertInstanceOf(Order::class, $order);

        return $order;
    }
}

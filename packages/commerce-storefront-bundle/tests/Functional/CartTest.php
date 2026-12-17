<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Functional;

use Phil\CommerceBundle\Domain\Model\Order;
use Phil\CommerceStorefrontBundle\Application\Carts;
use Phil\CommerceStorefrontBundle\Domain\Model\Cart;
use Phil\CommerceStorefrontBundle\Infrastructure\Doctrine\DoctrineCartRepository;
use Phil\CommerceStorefrontBundle\Infrastructure\Doctrine\DoctrineUnitOfWork;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\CartController;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\CartCookie;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\PrivatePages;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\StorefrontGuard;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\BrowserKit\Cookie as BrowserCookie;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Cookie;

/**
 * The cart in plain forms: opened by the first product added, found again by its cookie, its quantities changed and
 * its lines taken out, and refused without the CSRF token.
 */
#[CoversClass(CartController::class)]
#[CoversClass(Carts::class)]
#[CoversClass(CartCookie::class)]
#[CoversClass(StorefrontGuard::class)]
#[CoversClass(PrivatePages::class)]
#[CoversClass(DoctrineCartRepository::class)]
#[CoversClass(DoctrineUnitOfWork::class)]
final class CartTest extends StorefrontTestCase
{
    public function testTheFirstProductAddedOpensACartWhoseCookieHoldsATokenStoredHashed(): void
    {
        $this->addToCart('DICE', 2);

        $cookie = $this->client->getResponse()->headers->getCookies()[0] ?? null;
        self::assertInstanceOf(Cookie::class, $cookie);
        self::assertSame('phil_cart', $cookie->getName());
        self::assertTrue($cookie->isHttpOnly());
        self::assertSame(Cookie::SAMESITE_LAX, $cookie->getSameSite());
        self::assertSame('/', $cookie->getPath());
        self::assertMatchesRegularExpression('/^[A-Za-z0-9_-]{32}$/D', (string) $cookie->getValue());
        self::assertGreaterThan(time() + 29 * 86_400, $cookie->getExpiresTime());

        $cart = $this->entityManager()->find(Cart::class, hash('sha256', (string) $cookie->getValue()));
        self::assertInstanceOf(Cart::class, $cart);
        self::assertNull($cart->checkoutStartedAt());
        $order = $this->entityManager()->find(Order::class, $cart->orderNumber);
        self::assertInstanceOf(Order::class, $order);
        self::assertSame('web', $order->channel());
        self::assertSame(3_600, $order->itemsTotal()->minorUnits, "Two dice at the price of the channel's book.");
        self::assertNull($order->customer());

        $page = $this->client->request('GET', '/shop/cart');
        self::assertResponseIsSuccessful();
        self::assertSame('no-store, private', $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSame('same-origin', $this->client->getResponse()->headers->get('Referrer-Policy'));
        self::assertStringContainsString('Dice set', $page->filter('.phil-storefront__cart-item')->text());
        self::assertSame('2', $page->filter('input[name="quantities[0]"]')->attr('value'));
    }

    public function testASecondProductGoesToTheSameCart(): void
    {
        $this->addToCart('DICE');
        $this->addToCart('MAP', 3);
        $this->addToCart('DICE');

        self::assertSame([], $this->client->getResponse()->headers->getCookies(), 'No new cookie for a cart the browser has.');
        $page = $this->client->request('GET', '/shop/cart');
        self::assertSame(['2', '3'], $page->filter('input[type=number]')->each(static fn (Crawler $node): string => (string) $node->attr('value')));
    }

    public function testTheQuantitiesChangeAndALineGoesOut(): void
    {
        $this->addToCart('DICE');
        $this->addToCart('MAP');
        $page = $this->client->request('GET', '/shop/cart');
        $form = $page->filter('.phil-storefront__cart form')->form();
        $form['quantities[0]'] = '4';
        $form['quantities[1]'] = '0';
        $this->client->submit($form);
        self::assertResponseRedirects('/shop/cart', 303);

        $page = $this->client->request('GET', '/shop/cart');
        self::assertSame(['4'], $page->filter('input[type=number]')->each(static fn (Crawler $node): string => (string) $node->attr('value')));

        $this->client->request('POST', '/shop/cart/update', ['_token' => $this->token($page), 'remove' => 'product:DICE']);
        self::assertResponseRedirects('/shop/cart', 303);
        $this->client->request('GET', '/shop/cart');
        self::assertSelectorTextContains('.phil-storefront__empty', 'Your cart is empty.');
    }

    public function testAQuantityOutOfBoundsIsRefused(): void
    {
        $page = $this->client->request('GET', '/shop/products/DICE');
        $this->client->request('POST', '/shop/cart/add', ['_token' => $this->token($page), 'sku' => 'DICE', 'quantity' => '11']);
        self::assertResponseStatusCodeSame(422);

        $this->client->request('POST', '/shop/cart/add', ['_token' => $this->token($page), 'sku' => 'BOOK', 'quantity' => '1']);
        self::assertResponseStatusCodeSame(422, 'A product the channel does not let order.');

        $this->addToCart('DICE', 10);
        $this->client->request('POST', '/shop/cart/add', ['_token' => $this->token($page), 'sku' => 'DICE', 'quantity' => '1']);
        self::assertResponseStatusCodeSame(422, 'The line would hold more than the most.');
    }

    public function testAFormWithoutItsTokenChangesNothing(): void
    {
        $this->client->request('POST', '/shop/cart/add', ['sku' => 'DICE', 'quantity' => '1']);
        self::assertResponseStatusCodeSame(403);
        self::assertSame([], $this->client->getResponse()->headers->getCookies());

        $this->client->request('POST', '/shop/cart/update', ['_token' => 'forged', 'remove' => 'product:DICE']);
        self::assertResponseStatusCodeSame(403);

        $this->client->request('GET', '/shop/cart/add');
        self::assertResponseStatusCodeSame(405);
    }

    public function testAnUnknownCookieIsNoCart(): void
    {
        $this->client->getCookieJar()->set(new BrowserCookie('phil_cart', str_repeat('a', 32)));
        $this->client->request('GET', '/shop/cart');
        self::assertSelectorTextContains('.phil-storefront__empty', 'Your cart is empty.');

        $page = $this->client->request('GET', '/shop/products/DICE');
        $this->client->request('POST', '/shop/cart/update', ['_token' => $this->token($page), 'remove' => 'product:DICE']);
        self::assertResponseStatusCodeSame(422);
    }
}

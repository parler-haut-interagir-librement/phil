<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Functional;

use Phil\AccessLinks\Dbal\DbalInvitationStore;
use Phil\CommerceStorefrontBundle\Application\CustomerOrderList;
use Phil\CommerceStorefrontBundle\Application\GuestClaims;
use Phil\CommerceStorefrontBundle\Application\PaymentRetries;
use Phil\CommerceStorefrontBundle\Domain\Model\Cart;
use Phil\CommerceStorefrontBundle\Domain\Model\Checkout;
use Phil\CommerceStorefrontBundle\Infrastructure\AccessLinks\AccessLinksClaimLinks;
use Phil\CommerceStorefrontBundle\Infrastructure\Doctrine\DoctrineCustomerOrders;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\AccountController;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\ClaimController;
use Phil\CommerceStorefrontBundle\Infrastructure\Mailer\MailerClaimLinkSender;
use Phil\CommerceStorefrontBundle\Infrastructure\Security\OrderVoter;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestDelivery;
use Phil\DevTools\Testing\QueryBudget;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Mime\Email;

/**
 * The account of a signed-in customer, with the payment again of an order that owes, and the claim of a guest's order
 * afterwards: a one-time link sent to the address of the order, which opens without changing anything and attaches the
 * order once confirmed, and an order of another customer refused.
 */
#[CoversClass(AccountController::class)]
#[CoversClass(ClaimController::class)]
#[CoversClass(CustomerOrderList::class)]
#[CoversClass(GuestClaims::class)]
#[CoversClass(AccessLinksClaimLinks::class)]
#[CoversClass(MailerClaimLinkSender::class)]
#[CoversClass(DoctrineCustomerOrders::class)]
#[CoversClass(OrderVoter::class)]
#[CoversClass(PaymentRetries::class)]
final class AccountTest extends StorefrontTestCase
{
    use QueryBudget;

    public function testTheOrdersOfACustomerReadAFixedNumberOfQueries(): void
    {
        $this->signIn('ada');

        for ($placed = 0; $placed < 4; ++$placed) {
            $this->placeOrder();
        }

        $page = $this->assertQueryBudget(1, fn (): Crawler => $this->client->request('GET', '/shop/account/orders'));

        self::assertCount(4, $page->filter('.phil-storefront__orders a'));
    }

    public function testACustomerSeesTheirOrdersAndNotAnotherOnes(): void
    {
        $this->signIn('ada');
        $first = $this->placeOrder();
        $second = $this->placeOrder();

        $page = $this->client->request('GET', '/shop/account/orders');
        self::assertResponseIsSuccessful();
        self::assertSame('no-store, private', $this->client->getResponse()->headers->get('Cache-Control'));
        // Their order, newest first, is checked where the clock is set: two orders placed in one second come by number.
        self::assertEqualsCanonicalizing([$second, $first], $page->filter('.phil-storefront__orders a')->each(static fn (Crawler $node): string => trim($node->text())));

        $page = $this->client->request('GET', '/shop/account/orders/'.$first);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString('Map', $page->filter('.phil-storefront__lines')->text());

        $this->signIn('linus');
        $this->client->request('GET', '/shop/account/orders/'.$first);
        self::assertResponseStatusCodeSame(403);
        $page = $this->client->request('GET', '/shop/account/orders');
        self::assertCount(0, $page->filter('.phil-storefront__orders a'));

        $this->client->request('GET', '/shop/account/orders/NOPE');
        self::assertResponseStatusCodeSame(404);
    }

    public function testACustomerPaysAgainAnOrderThatOwesFromItsPage(): void
    {
        $this->signIn('ada');
        $paid = $this->placeOrder();
        $page = $this->client->request('GET', '/shop/account/orders/'.$paid);
        self::assertCount(0, $page->filter('main form'), 'A payment under way covers the order.');
        $this->client->request('POST', '/shop/account/orders/'.$paid.'/pay-again', ['_token' => $this->token($this->client->request('GET', '/shop/products/MAP'))]);
        self::assertResponseRedirects('/shop/account/orders/'.$paid, 303, 'An order that owes nothing gets no link.');

        $owing = $this->placeOrder('failing');
        $page = $this->client->request('GET', '/shop/account/orders/'.$owing);
        $action = '/shop/account/orders/'.$owing.'/pay-again';
        self::assertCount(1, $page->filter('form[action="'.$action.'"]'));

        $this->client->request('POST', $action, ['_token' => 'stale']);
        self::assertResponseStatusCodeSame(403);

        $this->client->submit($page->filter('form[action="'.$action.'"]')->form());
        self::assertSame(303, $this->client->getResponse()->getStatusCode());
        $link = (string) $this->client->getResponse()->headers->get('Location');
        self::assertMatchesRegularExpression('#^/shop/pay\?token=[\w-]+$#', $link);
        $page = $this->client->request('GET', $link);
        self::assertResponseIsSuccessful();
        self::assertStringContainsString($owing, $page->filter('main')->text());

        $this->signIn('linus');
        $this->client->request('POST', $action, ['_token' => $this->token($page)]);
        self::assertResponseStatusCodeSame(403, "Another customer's order gets no link.");
        $this->client->request('GET', $link);
        self::assertResponseIsSuccessful('The link it had stays the only one open.');
    }

    public function testAVisitorIsAskedToSignIn(): void
    {
        $this->client->request('GET', '/shop/account/orders');
        self::assertResponseStatusCodeSame(401);
    }

    public function testAGuestClaimsTheirOrderWithALinkSentToItsAddress(): void
    {
        $number = $this->placeOrder();
        $page = $this->client->request('GET', '/shop/checkout/complete');
        self::assertCount(1, $page->filter('form[action="/shop/checkout/claim"]'));

        $this->client->submit($page->filter('form[action="/shop/checkout/claim"]')->form());
        self::assertResponseRedirects('/shop/checkout/complete?sent=1', 303);
        self::assertEmailCount(1);
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame('buyer@example.com', $email->getTo()[0]->getAddress());
        self::assertSame('shop@example.com', $email->getFrom()[0]->getAddress());
        self::assertStringContainsString($number, (string) $email->getSubject());
        self::assertSame(1, preg_match('#http://localhost/shop/claim\?token=(\S+)#', (string) $email->getTextBody(), $match));
        $link = '/shop/claim?token='.$match[1];

        $this->client->followRedirect();
        self::assertSelectorTextContains('[role=status]', 'a link is on its way');
        $this->client->request('POST', '/shop/checkout/claim', ['_token' => $this->token($page)]);
        self::assertSame([$number], $this->invited(), 'One link per order.');

        $page = $this->client->request('GET', $link);
        self::assertResponseIsSuccessful();
        self::assertSame('no-referrer', $this->client->getResponse()->headers->get('Referrer-Policy'));
        self::assertStringContainsString($number, $page->filter('main')->text());
        self::assertCount(0, $page->filter('form'), 'A visitor signs in first.');
        self::assertSame('/login', $page->filter('a.isPrimary')->attr('href'));

        $this->signIn('ada');
        $page = $this->client->request('GET', $link);
        $this->client->submit($page->filter('main form')->form());
        self::assertResponseRedirects('/shop/account/orders/'.$number, 303);
        $this->entityManager()->clear();
        self::assertSame('customer-ada', $this->entityManager()->find(Checkout::class, $number)?->claimedBy());

        $this->client->request('GET', '/shop/account/orders/'.$number);
        self::assertResponseIsSuccessful();

        $this->client->submit($page->filter('main form')->form());
        self::assertResponseRedirects('/shop/account/orders/'.$number, 303, 'A second click leads to the order too.');
        $this->signIn('linus');
        $this->client->submit($page->filter('main form')->form());
        self::assertResponseStatusCodeSame(404, 'The order is of another customer.');
        $this->entityManager()->clear();
        self::assertSame('customer-ada', $this->entityManager()->find(Checkout::class, $number)?->claimedBy());

        $this->client->request('GET', $link);
        self::assertResponseStatusCodeSame(404, 'The link is used.');
        $this->client->request('GET', '/shop/claim?token=nothing');
        self::assertResponseStatusCodeSame(404);
    }

    public function testAClaimWithoutItsTokenChangesNothing(): void
    {
        $number = $this->placeOrder();
        $page = $this->client->request('GET', '/shop/checkout/complete');
        $this->client->submit($page->filter('form[action="/shop/checkout/claim"]')->form());
        $email = self::getMailerMessage();
        self::assertInstanceOf(Email::class, $email);
        self::assertSame(1, preg_match('#token=(\S+)#', (string) $email->getTextBody(), $match));

        $this->signIn('ada');
        $this->client->request('POST', '/shop/claim', ['token' => $match[1]]);
        self::assertResponseStatusCodeSame(403);
        $this->entityManager()->clear();
        self::assertNull($this->entityManager()->find(Checkout::class, $number)?->claimedBy());
    }

    public function testAnOrderOfACustomerOffersNoClaim(): void
    {
        $this->signIn('ada');
        $this->placeOrder();
        $page = $this->client->request('GET', '/shop/checkout/complete');

        self::assertCount(0, $page->filter('form[action="/shop/checkout/claim"]'));
        $page = $this->client->request('GET', '/shop/products/MAP');
        $this->client->request('POST', '/shop/checkout/claim', ['_token' => $this->token($page)]);
        self::assertResponseRedirects('/shop/checkout/complete?sent=1', 303, 'The same answer, whether a link went or not.');
        self::assertSame([], $this->invited());
    }

    /**
     * @return list<string> the orders a claim link was issued for
     */
    private function invited(): array
    {
        /** @var list<string> */
        return $this->entityManager()->getConnection()->fetchFirstColumn('SELECT recipient FROM '.DbalInvitationStore::INVITATION_TABLE);
    }

    private function signIn(string $user): void
    {
        $this->client->setServerParameter('PHP_AUTH_USER', $user);
        $this->client->setServerParameter('PHP_AUTH_PW', $user);
    }

    private function placeOrder(string $paymentMethod = 'offline'): string
    {
        TestDelivery::$enabled = false;
        $this->client->getCookieJar()->expire('phil_cart');
        $this->addToCart('MAP');
        $this->giveDetails();
        $page = $this->client->request('GET', '/shop/checkout/review');
        $this->client->request('POST', '/shop/checkout/place', ['_token' => $this->token($page), 'idempotency_key' => (string) $page->filter('input[name=idempotency_key]')->attr('value'), 'payment_method' => $paymentMethod]);
        self::assertResponseRedirects('/shop/checkout/complete', 303);
        $this->entityManager()->clear();
        $cart = $this->entityManager()->find(Cart::class, hash('sha256', (string) $this->client->getCookieJar()->get('phil_cart')?->getValue()));
        self::assertInstanceOf(Cart::class, $cart);

        return $cart->orderNumber;
    }
}

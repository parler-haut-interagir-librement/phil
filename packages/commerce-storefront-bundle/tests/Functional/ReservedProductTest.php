<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Functional;

use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Audience;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Shopper;
use Phil\CommerceStorefrontBundle\Application\Carts;
use Phil\CommerceStorefrontBundle\Application\CheckoutFlow;
use Phil\CommerceStorefrontBundle\Application\ProductDetails;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\CartController;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\CatalogueController;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\StorefrontContext;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestAccounts;
use Phil\CommerceStorefrontBundle\Tests\Functional\App\TestGroups;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;

/**
 * A sale reserved to some people, from its page to its order: the others get the answers of a product that does not
 * exist.
 */
#[CoversClass(CatalogueController::class)]
#[CoversClass(CartController::class)]
#[CoversClass(ProductDetails::class)]
#[CoversClass(Carts::class)]
#[CoversClass(CheckoutFlow::class)]
#[CoversClass(StorefrontContext::class)]
final class ReservedProductTest extends StorefrontTestCase
{
    public function testAReservedProductAnswersTheOthersAsOneThatDoesNotExist(): void
    {
        $this->reserve('DICE', Audience::of(['club'], ['customer-ada']));

        foreach ([null, 'linus'] as $user) {
            $reserved = $this->answerTo($user, 'GET', '/shop/products/DICE');

            self::assertSame(404, $reserved[0]);
            self::assertSame($this->answerTo($user, 'GET', '/shop/products/NOPE'), $reserved);
        }

        $this->visit('ada', 'GET', '/shop/products/DICE');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('.phil-storefront__price', '18.00');
        $this->assertNotStored();
    }

    public function testTheOthersCannotAddAReservedProductToTheirCart(): void
    {
        $token = $this->token($this->client->request('GET', '/shop/products/MAP'));
        $this->reserve('DICE', Audience::of(customers: ['customer-ada']));

        foreach ([null, 'linus'] as $user) {
            $reserved = $this->answerTo($user, 'POST', '/shop/cart/add', ['_token' => $token, 'sku' => 'DICE']);

            self::assertSame(422, $reserved[0]);
            self::assertSame($this->answerTo($user, 'POST', '/shop/cart/add', ['_token' => $token, 'sku' => 'NOPE']), $reserved);
        }

        self::assertCount(0, $this->client->request('GET', '/shop/cart')->filter('.phil-storefront__cart-item'));
    }

    public function testAnAnnouncedProductIsShownToTheOthersWithoutBeingSold(): void
    {
        $token = $this->token($this->client->request('GET', '/shop/products/MAP'));
        $this->reserve('DICE', Audience::of(customers: ['customer-ada'], announced: true));

        $page = $this->client->request('GET', '/shop/products/DICE');
        self::assertResponseIsSuccessful();
        self::assertCount(0, $page->filter('form.phil-storefront__add'));
        $this->assertNotStored();

        $this->client->request('POST', '/shop/cart/add', ['_token' => $token, 'sku' => 'DICE']);
        self::assertResponseStatusCodeSame(422);

        self::assertCount(1, $this->visit('ada', 'GET', '/shop/products/DICE')->filter('form.phil-storefront__add'));
    }

    public function testAFamilyShowsItsReservedVariantToItsAudienceOnly(): void
    {
        $this->reserve('SHIRT-M', Audience::of(customers: ['customer-ada']));

        self::assertSame(['SHIRT-S'], $this->variants($this->client->request('GET', '/shop/products/SHIRT')));
        $this->assertNotStored();
        self::assertSame(['SHIRT-M', 'SHIRT-S'], $this->variants($this->visit('ada', 'GET', '/shop/products/SHIRT')));
    }

    public function testAReservedSubFamilyLeavesNoTraceOnItsFamilysPage(): void
    {
        $tee = Product::create('TEE', ProductKind::Physical, 'T-shirt', Money::of(1_500, Currency::of('CAD')), 'goods');
        $tee->defineAxes(['colour', 'size'], ['colour']);
        $this->entityManager()->persist($tee);

        foreach (['black', 'white'] as $colour) {
            $subFamily = Product::subFamily($tee, 'TEE-'.$colour, ['colour' => $colour]);
            $this->entityManager()->persist($subFamily);

            foreach (['M', 'S'] as $size) {
                $this->entityManager()->persist(Product::variant($tee, $subFamily->sku.'-'.$size, ['colour' => $colour, 'size' => $size], subFamily: $subFamily));
            }
        }

        $this->entityManager()->flush();
        $this->reserve('TEE-black', Audience::of(customers: ['customer-ada']));
        $details = $this->service(ProductDetails::class);

        $guest = $details->of('TEE', 'web');
        self::assertSame(['colour' => ['white'], 'size' => ['M', 'S']], $guest?->choices);
        self::assertSame(['TEE-white-M', 'TEE-white-S'], array_column($guest->variants, 'sku'));
        self::assertTrue($guest->reserved);
        self::assertNull($details->of('TEE-black-M', 'web'));

        $member = $details->of('TEE', 'web', shopper: Shopper::of('customer-ada'));
        self::assertSame(['colour' => ['black', 'white'], 'size' => ['M', 'S']], $member?->choices);
        self::assertCount(4, $member->variants);
        self::assertSame([], $details->of('DICE', 'web')?->choices);
        self::assertFalse($details->of('SHIRT', 'web')?->reserved);
    }

    public function testACustomerNamedByTheAudienceBuysTheProduct(): void
    {
        $this->reserve('DICE', Audience::of(customers: ['customer-ada']));
        $this->client->setServerParameters(['HTTP_SEC_FETCH_SITE' => 'same-origin', 'PHP_AUTH_USER' => 'ada', 'PHP_AUTH_PW' => 'ada']);

        $this->addToCart('DICE');
        $this->giveDetails();
        $delivery = $this->client->request('GET', '/shop/checkout/delivery');
        $this->client->request('POST', '/shop/checkout/delivery', ['_token' => $this->token($delivery), 'method' => 'pickup']);
        $review = $this->client->request('GET', '/shop/checkout/review');
        $this->client->request('POST', '/shop/checkout/place', $this->placement($review, 'offline'));

        self::assertResponseRedirects('/shop/checkout/complete', 303);
    }

    public function testAGroupOpensThePageAndTheCart(): void
    {
        $this->reserve('DICE', Audience::of(['club']));
        TestGroups::$groups = ['' => ['press'], 'customer-ada' => ['club']];

        $this->client->request('GET', '/shop/products/DICE');
        self::assertResponseStatusCodeSame(404);

        TestGroups::$groups = ['' => ['club']];
        $this->addToCart('DICE');
        self::assertCount(1, $this->client->request('GET', '/shop/cart')->filter('.phil-storefront__cart-item'));
    }

    public function testAUserNamedByAnEmailAddressIsAdmittedByTheirGroupsOnly(): void
    {
        $this->reserve('DICE', Audience::of(['club'], ['customer-ada']));
        TestAccounts::$byEmail = true;

        $this->visit('ada', 'GET', '/shop/products/DICE');
        self::assertResponseStatusCodeSame(404);

        TestGroups::$groups = ['ada@example.com' => ['club']];
        $this->visit('ada', 'GET', '/shop/products/DICE');
        self::assertResponseIsSuccessful();
    }

    public function testAnOpenProductNeverAsksWhoLooks(): void
    {
        TestGroups::$asked = 0;

        $this->visit('ada', 'GET', '/shop/products/DICE');
        self::assertResponseIsSuccessful();
        self::assertStringNotContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSame(0, TestGroups::$asked);

        $this->visit('ada', 'GET', '/shop/products/NOPE');
        self::assertSame(1, TestGroups::$asked);
    }

    private function assertNotStored(): void
    {
        self::assertStringContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertStringContainsString('private', (string) $this->client->getResponse()->headers->get('Cache-Control'));
    }

    private function reserve(string $sku, Audience $audience): void
    {
        $product = $this->entityManager()->find(Product::class, $sku);
        self::assertInstanceOf(Product::class, $product);
        $product->reserveFor($audience);
        $this->entityManager()->flush();
        $this->entityManager()->clear();
    }

    /**
     * @return list<string>
     */
    private function variants(Crawler $page): array
    {
        return $page->filter('select[name=sku] option')->each(static fn (Crawler $node): string => (string) $node->attr('value'));
    }

    /**
     * @param array<string, string> $form
     */
    private function visit(?string $user, string $method, string $path, array $form = []): Crawler
    {
        return $this->client->request($method, $path, $form, server: null === $user ? [] : ['PHP_AUTH_USER' => $user, 'PHP_AUTH_PW' => $user]);
    }

    /**
     * What tells two answers apart, the SKU asked for left out.
     *
     * @param array<string, string> $form
     *
     * @return array{int, string|null, string, int}
     */
    private function answerTo(?string $user, string $method, string $path, array $form = []): array
    {
        // Each answer is the first one of its browser: the session of an earlier one changes the cookies.
        $this->client->getCookieJar()->clear();
        $this->visit($user, $method, $path, $form);
        $response = $this->client->getResponse();
        preg_match('~<title>(.*?)</title>~s', (string) $response->getContent(), $title);

        return [$response->getStatusCode(), $response->headers->get('Cache-Control'), $title[1] ?? '', \count($response->headers->getCookies())];
    }
}

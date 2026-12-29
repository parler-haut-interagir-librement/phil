<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Functional;

use Phil\CommerceBundle\Domain\Channel\Offer;
use Phil\CommerceBundle\Domain\Channel\Visibility;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceStorefrontBundle\Application\Catalogue;
use Phil\CommerceStorefrontBundle\Application\DisplayPrices;
use Phil\CommerceStorefrontBundle\Application\ProductDetails;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\CatalogueController;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\Pages;
use Phil\CommerceStorefrontBundle\Infrastructure\Http\StorefrontContext;
use Phil\DevTools\Testing\QueryBudget;
use PHPUnit\Framework\Attributes\CoversClass;
use Symfony\Component\DomCrawler\Crawler;

/**
 * The list and the products' pages, read as a browser without JavaScript reads them: links for the pages and the
 * filters, the channel's prices, the schema of a product, and nothing of what the channel hides.
 */
#[CoversClass(CatalogueController::class)]
#[CoversClass(Catalogue::class)]
#[CoversClass(ProductDetails::class)]
#[CoversClass(DisplayPrices::class)]
#[CoversClass(StorefrontContext::class)]
#[CoversClass(Pages::class)]
final class CatalogueTest extends StorefrontTestCase
{
    use QueryBudget;

    public function testTheListPagesThroughTheListedProductsWithACursor(): void
    {
        $page = $this->client->request('GET', '/shop/');

        self::assertResponseIsSuccessful();
        self::assertSame(['Rule book', 'Dice set'], $page->filter('.phil-storefront__product h2')->each(static fn (Crawler $node): string => trim($node->text())));
        self::assertSame('/shop/?after=DICE', $page->filter('a[rel=next]')->attr('href'));

        $next = $this->client->request('GET', '/shop/?after=DICE');

        self::assertSame(['Map', 'Shirt'], $next->filter('.phil-storefront__product h2')->each(static fn (Crawler $node): string => trim($node->text())));
        self::assertCount(0, $next->filter('a[rel=next]'), 'The variants, the unlisted and the withdrawn products are not listed.');
        self::assertSame('/shop/', $next->filter('.phil-storefront__pages a')->first()->attr('href'));
    }

    public function testTheListReadsAFixedNumberOfQueries(): void
    {
        $page = $this->assertQueryBudget(2, fn (): Crawler => $this->client->request('GET', '/shop/'));

        self::assertCount(2, $page->filter('.phil-storefront__product'));
    }

    public function testTheFiltersAreALinkToShare(): void
    {
        $page = $this->client->request('GET', '/shop/?available=1&min=600&max=99999');

        self::assertSame(['Dice set', 'Shirt'], $page->filter('.phil-storefront__product h2')->each(static fn (Crawler $node): string => trim($node->text())));
        self::assertNotNull($page->filter('input[name=available]')->attr('checked'));
        self::assertSame('600', $page->filter('input[name=min]')->attr('value'));
    }

    public function testAProductPageShowsTheChannelsPriceAndItsSchema(): void
    {
        $page = $this->client->request('GET', '/shop/products/DICE');

        self::assertResponseIsSuccessful();
        self::assertStringContainsString('18.00', $page->filter('.phil-storefront__price')->text());
        self::assertSame('DICE', $page->filter('form input[name=sku]')->attr('value'));
        $schema = json_decode($page->filter('script[type="application/ld+json"]')->text(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($schema);
        self::assertSame('Product', $schema['@type']);
        self::assertSame('http://localhost/shop/products/DICE', $schema['url']);
        self::assertIsArray($schema['offers']);
        self::assertSame('18.00', $schema['offers']['price']);
        self::assertStringNotContainsString('_token', $page->filter('script[type="application/ld+json"]')->text());
    }

    public function testAFamilyOffersItsVariants(): void
    {
        $page = $this->client->request('GET', '/shop/products/SHIRT');

        self::assertSame(['SHIRT-M', 'SHIRT-S'], $page->filter('select[name=sku] option')->each(static fn (Crawler $node): string => (string) $node->attr('value')));
        self::assertCount(0, $page->filter('.phil-storefront__detail > .phil-storefront__price'));
        $schema = json_decode($page->filter('script[type="application/ld+json"]')->text(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($schema);
        self::assertArrayNotHasKey('offers', $schema, 'A family is not sold itself.');
    }

    public function testAProductNotOrderableHasNoForm(): void
    {
        $page = $this->client->request('GET', '/shop/products/BOOK');

        self::assertCount(0, $page->filter('form.phil-storefront__add'));
        self::assertSelectorTextContains('.isBadge', 'Unavailable');
        self::assertSame('https://schema.org/OutOfStock', $this->availability($page));
    }

    public function testTheVariantOfAFamilyNotOrderableIsOutOfStockInTheSchema(): void
    {
        self::assertSame('https://schema.org/InStock', $this->availability($this->client->request('GET', '/shop/products/SHIRT-M')));

        $entityManager = $this->entityManager();
        $entityManager->find(Product::class, 'SHIRT')?->changeOffer(Offer::of(Visibility::Listed, false));
        $entityManager->flush();

        self::assertSame('https://schema.org/OutOfStock', $this->availability($this->client->request('GET', '/shop/products/SHIRT-M')));
    }

    public function testAnUnlistedProductHasAPageButAHiddenOneDoesNot(): void
    {
        $this->client->request('GET', '/shop/products/SECRET');
        self::assertResponseIsSuccessful();

        $this->client->request('GET', '/shop/products/GONE');
        self::assertResponseStatusCodeSame(404);

        $this->client->request('GET', '/shop/products/NOPE');
        self::assertResponseStatusCodeSame(404);
    }

    public function testTheListIsNotPrivate(): void
    {
        $this->client->request('GET', '/shop/');

        self::assertStringNotContainsString('no-store', (string) $this->client->getResponse()->headers->get('Cache-Control'));
        self::assertSame([], $this->client->getResponse()->headers->getCookies());
    }

    private function availability(Crawler $page): mixed
    {
        $schema = json_decode($page->filter('script[type="application/ld+json"]')->text(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($schema);
        self::assertIsArray($schema['offers']);

        return $schema['offers']['availability'];
    }
}

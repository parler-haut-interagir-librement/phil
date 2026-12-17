<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Tests\Unit\Application;

use Override;
use Phil\CommerceBundle\Domain\Channel\Offer;
use Phil\CommerceBundle\Domain\Channel\Visibility;
use Phil\CommerceCatalogBundle\Application\Contract\ProductClassification;
use Phil\CommerceCatalogBundle\Application\Contract\ProductListing;
use Phil\CommerceCatalogBundle\Application\ListedProduct;
use Phil\CommerceCatalogBundle\Application\ProductPage;
use Phil\CommerceCatalogBundle\Domain\Model\Product;
use Phil\CommerceCatalogBundle\Domain\Product\ProductKind;
use Phil\CommerceStorefrontBundle\Application\Catalogue;
use Phil\CommerceStorefrontBundle\Application\CataloguePage;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\CatalogueFilter;
use Phil\Money\Currency;
use Phil\Money\Money;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use SortDirection;

/**
 * The list read in chunks of the catalogue's listing: the filters kept, the variants and the unlisted left out, the
 * cursor of the next page, and the work bounded however few products pass.
 */
#[CoversClass(Catalogue::class)]
#[CoversClass(CataloguePage::class)]
final class CatalogueTest extends TestCase
{
    public function testAPageStopsAtItsLimitWithACursor(): void
    {
        $listing = new FakeListing($this->products(250));
        $page = new Catalogue($listing)->page('web', CatalogueFilter::none(), null, 24);

        self::assertCount(24, $page->products);
        self::assertSame('P0023', $page->next);
        self::assertSame([[null, 100]], $listing->calls);

        $next = new Catalogue($listing)->page('web', CatalogueFilter::none(), $page->next, 24);
        self::assertSame('P0024', $next->products[0]->sku);
    }

    public function testTheLastPageHasNoCursor(): void
    {
        $page = new Catalogue(new FakeListing($this->products(5)))->page('web', CatalogueFilter::none(), null, 5);

        self::assertCount(5, $page->products);
        self::assertNull($page->next);
    }

    public function testAFullPageWhoseRestShowsNothingHasNoCursor(): void
    {
        $products = $this->products(3);
        $products[] = $this->listed('Z-VARIANT', 100, family: 'P0000');
        $page = new Catalogue(new FakeListing($products))->page('web', CatalogueFilter::none(), null, 3);

        self::assertCount(3, $page->products);
        self::assertNull($page->next);
    }

    public function testAFullPageAtTheEndOfAChunkGivesItsCursor(): void
    {
        $page = new Catalogue(new FakeListing($this->products(150)))->page('web', CatalogueFilter::none(), null, 50);
        self::assertSame('P0049', $page->next);

        $exact = new Catalogue(new FakeListing($this->products(200)))->page('web', CatalogueFilter::of(null, false, 9_900), null, 1);
        self::assertSame(['P0099'], array_map(static fn (ListedProduct $product): string => $product->sku, $exact->products));
        self::assertSame('P0099', $exact->next, 'The page filled on the last product of a chunk goes on from there.');

        $alone = new Catalogue(new FakeListing($this->products(200)))->page('web', CatalogueFilter::of(null, false, 9_900, 9_900), null, 1);
        self::assertSame('P0099', $alone->next, 'A page filled on the last product of a chunk goes on from there, though the chunk after it shows nothing.');
    }

    public function testTheWorkIsBoundedWhenFewProductsPass(): void
    {
        $listing = new FakeListing($this->products(1_000));
        $page = new Catalogue($listing)->page('web', CatalogueFilter::of(null, false, 99_000), null, 10);

        self::assertSame([], $page->products);
        self::assertSame('P0499', $page->next, 'Reading stops after five chunks, where the next page goes on.');
        self::assertCount(Catalogue::MAX_CHUNKS, $listing->calls);
        self::assertSame([null, 'P0099', 'P0199', 'P0299', 'P0399'], array_column($listing->calls, 0));
    }

    public function testFiltersKeepWhatPasses(): void
    {
        $products = [
            $this->listed('A', 500),
            $this->listed('B', 1_500, Offer::of(Visibility::Listed, false)),
            $this->listed('C', 2_500),
            $this->listed('D', 1_000, Offer::of(Visibility::Unlisted)),
            $this->listed('E', 1_000, family: 'A'),
        ];
        $catalogue = new Catalogue(new FakeListing($products), new FakeClassification(['dice' => ['A', 'C']]));

        self::assertSame(['A', 'B', 'C'], $this->skus($catalogue->page('web', CatalogueFilter::none())));
        self::assertSame(['A', 'C'], $this->skus($catalogue->page('web', CatalogueFilter::of(null, true))));
        self::assertSame(['B'], $this->skus($catalogue->page('web', CatalogueFilter::of(null, false, 1_000, 2_000))));
        self::assertSame(['A', 'C'], $this->skus($catalogue->page('web', CatalogueFilter::of('dice'))));
        self::assertSame([], $this->skus($catalogue->page('web', CatalogueFilter::of('books'))));
        self::assertSame(['A', 'B', 'C'], $this->skus(new Catalogue(new FakeListing($products))->page('web', CatalogueFilter::of('dice'))), 'Without a classification, the category is no filter.');
    }

    public function testAPageHoldsTwentyFourProductsByDefault(): void
    {
        self::assertCount(24, new Catalogue(new FakeListing($this->products(200)))->page('web', CatalogueFilter::none())->products);
    }

    public function testTheLimitIsBounded(): void
    {
        $catalogue = new Catalogue(new FakeListing($this->products(200)));

        self::assertCount(Catalogue::MAX_PAGE, $catalogue->page('web', CatalogueFilter::none(), null, 1_000)->products);
        self::assertCount(1, $catalogue->page('web', CatalogueFilter::none(), null, 0)->products);
    }

    /**
     * @return list<string>
     */
    private function skus(CataloguePage $page): array
    {
        return array_map(static fn (ListedProduct $product): string => $product->sku, $page->products);
    }

    /**
     * @return list<ListedProduct>
     */
    private function products(int $count): array
    {
        $products = [];

        for ($index = 0; $index < $count; ++$index) {
            $products[] = $this->listed(\sprintf('P%04d', $index), $index * 100);
        }

        return $products;
    }

    private function listed(string $sku, int $price, ?Offer $offer = null, ?string $family = null): ListedProduct
    {
        return new ListedProduct($sku, ProductKind::Physical, $sku, Money::of($price, Currency::of('CAD')), 'goods', $offer ?? Offer::full(), family: $family);
    }
}

/**
 * The catalogue's listing over a list in memory, by SKU, recording each call.
 */
final class FakeListing implements ProductListing
{
    /** @var list<array{string|null, int}> */
    public array $calls = [];

    /**
     * @param list<ListedProduct> $products by SKU
     */
    public function __construct(
        private readonly array $products,
    ) {
    }

    #[Override]
    public function page(?string $channel, ?string $after = null, int $limit = 50, ?string $locale = null, bool $families = true, SortDirection $direction = SortDirection::Ascending): ProductPage
    {
        $this->calls[] = [$after, $limit];
        $rest = array_values(array_filter($this->products, static fn (ListedProduct $product): bool => null === $after || strcmp($product->sku, $after) > 0));
        $page = \array_slice($rest, 0, $limit);

        return new ProductPage($page, \count($rest) > $limit ? array_last($page)?->sku : null);
    }
}

/**
 * Categories in memory.
 */
final readonly class FakeClassification implements ProductClassification
{
    /**
     * @param array<string, list<string>> $categories key → SKUs
     */
    public function __construct(
        private array $categories,
    ) {
    }

    #[Override]
    public function tag(Product $product, array $names): array
    {
        return [];
    }

    #[Override]
    public function tagsOf(Product $product): array
    {
        return [];
    }

    #[Override]
    public function categorize(Product $product, array $keys): void
    {
    }

    #[Override]
    public function categoriesOf(Product $product): array
    {
        return [];
    }

    #[Override]
    public function inCategory(string $key): array
    {
        return $this->categories[$key] ?? [];
    }

    #[Override]
    public function forget(Product $product): void
    {
    }
}

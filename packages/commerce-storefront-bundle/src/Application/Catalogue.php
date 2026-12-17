<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Application;

use Phil\CommerceCatalogBundle\Application\Contract\ProductClassification;
use Phil\CommerceCatalogBundle\Application\Contract\ProductListing;
use Phil\CommerceCatalogBundle\Application\ListedProduct;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\CatalogueFilter;

/**
 * The products a channel lists, page by page with the catalogue's cursor, narrowed by a filter: families and products
 * of their own, never the variants, which their family's page offers.
 *
 * The catalogue's listing has no filter of its own, so the list reads its pages in chunks and keeps what passes. The
 * work is bounded: at most `MAX_CHUNKS` chunks are read for one page, and a page that found fewer products than asked
 * still gives the cursor where reading stopped, so that the next page goes on from there. A full page reads the rest
 * of its chunk to give no cursor when nothing after it would be shown.
 */
final readonly class Catalogue
{
    public const int CHUNK = 100;

    public const int MAX_CHUNKS = 5;

    public const int MAX_PAGE = 60;

    public function __construct(
        private ProductListing $listing,
        private ?ProductClassification $classification = null,
    ) {
    }

    /**
     * @param int $limit the products of the page, brought within 1 to `MAX_PAGE`
     */
    public function page(?string $channel, CatalogueFilter $filter, ?string $after = null, int $limit = 24, ?string $locale = null): CataloguePage
    {
        $limit = max(1, min(self::MAX_PAGE, $limit));
        $category = null === $filter->category || !$this->classification instanceof ProductClassification ? null : array_flip($this->classification->inCategory($filter->category));
        $products = [];
        $cursor = $after;

        for ($chunk = 0; $chunk < self::MAX_CHUNKS; ++$chunk) {
            $page = $this->listing->page($channel, $cursor, self::CHUNK, $locale);

            foreach ($page->products as $product) {
                $passes = $this->passes($product, $filter, $category);

                // Once the page is full, the rest of the chunk only tells whether a next page has anything to show.
                if (\count($products) === $limit) {
                    if ($passes) {
                        return new CataloguePage($products, $cursor);
                    }
                } elseif ($passes) {
                    $products[] = $product;
                }

                $cursor = $product->sku;
            }

            if (null === $page->next) {
                return new CataloguePage($products, null);
            }

            if (\count($products) === $limit) {
                return new CataloguePage($products, $cursor);
            }

            $cursor = $page->next;
        }

        return new CataloguePage($products, $cursor);
    }

    /**
     * @param array<string, int>|null $category the SKUs of the category, as keys
     */
    private function passes(ListedProduct $product, CatalogueFilter $filter, ?array $category): bool
    {
        if (null !== $product->family || !$product->offer->isListed()) {
            return false;
        }

        if (null !== $category && !isset($category[$product->sku])) {
            return false;
        }

        if ($filter->availableOnly && !$product->offer->orderable) {
            return false;
        }

        return $filter->acceptsPrice($product->price->minorUnits);
    }
}

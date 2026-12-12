<?php

declare(strict_types=1);

namespace Phil\CommerceCatalogBundle\Application\Contract;

use Phil\CommerceCatalogBundle\Application\ProductPage;
use Phil\CommerceCatalogBundle\Domain\ValueObject\Shopper;
use SortDirection;

/**
 * The products a channel shows to one shopper, as `ProductListing` lists them, with the reserved sales their audiences
 * admit them to: such a page varies by shopper, and is never kept in a shared cache. `DbalProductListing` implements
 * both.
 */
interface ShopperListing
{
    /**
     * @param Shopper     $shopper  who looks
     * @param string|null $channel  the channel whose selection is listed; none lists what every channel sells
     * @param string|null $after    the cursor of the page before, `ProductPage::$next`
     * @param int         $limit    the products of the page, 1 to `ProductListing::MAX_LIMIT`
     * @param string|null $locale   the locale of the names, along its fallback chain; none gives each product's own name
     * @param bool        $families whether families are listed beside their variants
     */
    public function pageFor(Shopper $shopper, ?string $channel, ?string $after = null, int $limit = 50, ?string $locale = null, bool $families = true, SortDirection $direction = SortDirection::Ascending): ProductPage;
}

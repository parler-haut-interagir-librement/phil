<?php

declare(strict_types=1);

namespace Phil\CommerceReportsBundle\Application\Report;

use Override;
use Phil\CommerceReportsBundle\Application\Contract\AddedProducts;
use Phil\ReportingBundle\Application\Contract\ReportDefinition;
use Phil\ReportingBundle\Application\Report\ReportRequest;

/**
 * The products added to the catalogue in the period, by the creation of their records: what the shop started to
 * offer, not the stock it held when the period closed.
 */
final readonly class AddedProductsReport implements ReportDefinition
{
    public function __construct(
        private AddedProducts $products,
    ) {
    }

    #[Override]
    public static function key(): string
    {
        return 'commerce_products_added';
    }

    #[Override]
    public function title(): string
    {
        return 'Products added';
    }

    #[Override]
    public function columns(ReportRequest $request): array
    {
        return ['SKU', 'Product', 'Category', 'Added on'];
    }

    #[Override]
    public function rows(ReportRequest $request): iterable
    {
        foreach ($this->products->between($request->period) as $product) {
            yield [$product->sku, $product->product, $product->category ?? '', $product->addedAt->format('Y-m-d')];
        }
    }
}

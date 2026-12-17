<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Http;

use Phil\CommerceStorefrontBundle\Application\Catalogue;
use Phil\CommerceStorefrontBundle\Application\ProductDetails;
use Phil\CommerceStorefrontBundle\Application\ProductView;
use Phil\CommerceStorefrontBundle\Domain\ValueObject\CatalogueFilter;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/**
 * The list and the products' pages: plain GET pages, cacheable by a shared cache, whose filters are links.
 */
final readonly class CatalogueController
{
    public const string LIST = 'phil_commerce_storefront_catalogue';

    public const string PRODUCT = 'phil_commerce_storefront_product';

    /**
     * @param array<string, string> $categories category key → label, offered as a filter
     */
    public function __construct(
        private Catalogue $catalogue,
        private ProductDetails $details,
        private StorefrontContext $context,
        private Pages $pages,
        private array $categories = [],
        private int $pageSize = 24,
    ) {
    }

    public function list(Request $request): Response
    {
        $filter = CatalogueFilter::fromQuery($request->query->all());
        $after = $request->query->getString('after');
        $after = 1 === preg_match('/^[\x21-\x7E]{1,128}$/D', $after) ? $after : null;

        $page = $this->catalogue->page($this->context->channel($request), $filter, $after, max(1, min(Catalogue::MAX_PAGE, $this->pageSize)), $request->getLocale());

        return $this->pages->render('catalogue/index.html.twig', [
            'page' => $page,
            'filter' => $filter,
            'categories' => $this->categories,
            'next_url' => null === $page->next ? null : $this->pages->url(self::LIST, [...$filter->toQuery(), 'after' => $page->next]),
            'first_url' => null === $after ? null : $this->pages->url(self::LIST, $filter->toQuery()),
        ]);
    }

    public function product(Request $request, string $sku): Response
    {
        $view = $this->details->of($sku, $this->context->channel($request), $request->getLocale(), $this->pages->url(self::PRODUCT, ['sku' => $sku], true));

        if (!$view instanceof ProductView) {
            throw new NotFoundHttpException('No such product here.');
        }

        return $this->pages->render('product/show.html.twig', ['view' => $view]);
    }
}

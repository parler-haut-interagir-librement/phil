<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Tests\Functional\App;

use Phil\Money\Currency;
use Phil\Money\Money;
use Symfony\Component\HttpFoundation\Response;
use Twig\Environment;

/**
 * A product page sold in Canadian dollars, its price followed by the indicative price and the currency menu.
 */
final readonly class ProductController
{
    public function __construct(
        private Environment $twig,
    ) {
    }

    public function __invoke(): Response
    {
        return new Response($this->twig->render('product.html.twig', ['price' => Money::ofDecimal('19.99', Currency::of('CAD'))]));
    }
}

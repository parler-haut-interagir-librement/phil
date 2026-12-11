<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Twig;

use Override;
use Twig\Extension\AbstractExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

/**
 * `{{ price|indicative_price }}` — "about US$15.01 at the Bank of Canada rate of Dec 8, 2026", or nothing — and
 * `currency_menu()`, the offered currencies for `@PhilCurrencyDisplay/menu.html.twig`.
 *
 * The work is done by {@see CurrencyDisplayRuntime}, built only by a template that uses either.
 */
final class CurrencyDisplayExtension extends AbstractExtension
{
    #[Override]
    public function getFilters(): array
    {
        return [new TwigFilter('indicative_price', [CurrencyDisplayRuntime::class, 'indicativePrice'])];
    }

    #[Override]
    public function getFunctions(): array
    {
        return [new TwigFunction('currency_menu', [CurrencyDisplayRuntime::class, 'menu'])];
    }
}

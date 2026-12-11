<?php

declare(strict_types=1);

namespace Phil\CurrencyDisplay\Twig;

/**
 * The offered currencies as the menu lists them, and the one the visitor sees.
 */
final readonly class CurrencyMenu
{
    /**
     * @param array<string, string> $currencies the name of each offered currency in the page's locale, by code
     */
    public function __construct(
        public array $currencies,
        public string $selected,
    ) {
    }
}

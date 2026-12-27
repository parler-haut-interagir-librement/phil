<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Application\Contract;

use Phil\LocaleDimensions\Locale;

/**
 * Translates the parameters of the current page's address, such as a slug written in each language.
 *
 * Every implementation is asked in turn, each with what the one before it returned.
 */
interface LocalizedRouteParameters
{
    /**
     * @param array<string, mixed> $parameters the parameters of the route, without `_locale`
     *
     * @return array<string, mixed>|null the parameters in the language, unchanged for a route it does not know; null
     *                                   when the page does not exist in it, which leaves the language out of the switcher
     */
    public function translate(string $route, array $parameters, Locale $locale): ?array;
}

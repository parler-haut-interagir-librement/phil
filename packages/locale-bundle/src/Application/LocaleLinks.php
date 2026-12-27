<?php

declare(strict_types=1);

namespace Phil\LocaleBundle\Application;

use Phil\LocaleBundle\Application\Contract\LocalizedRouteParameters;
use Phil\LocaleDimensions\Locale;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Exception\ExceptionInterface as RoutingException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The addresses of one page in each language of the site: its route, with `_locale` changed and the query kept, on the
 * host of the language when each has its own.
 */
final readonly class LocaleLinks
{
    /** The query parameters that force a language, which an address in another one must not carry along. */
    private const array DROPPED = ['_locale' => true, 'ui_locales' => true];

    /**
     * @param iterable<LocalizedRouteParameters> $translators
     */
    public function __construct(
        private SiteLocales $locales,
        private UrlGeneratorInterface $urls,
        private iterable $translators = [],
    ) {
    }

    /**
     * One link per language the page exists in, in the order of the configuration. A route that names its language and has
     * no address in another one does not exist in it: posting a choice would bring the same page back.
     *
     * @return list<LocaleLink>
     */
    public function of(Request $request): array
    {
        $links = [];
        $namesLocale = self::namesLocale($request);

        foreach ($this->locales->all() as $served) {
            $parameters = $this->parameters($request, $served->locale);

            if (null === $parameters) {
                continue;
            }

            $url = $this->address($request, $served, $parameters);
            $isCurrent = $request->getLocale() === $served->locale->value;

            if (null !== $url || $isCurrent || !$namesLocale) {
                $links[] = new LocaleLink($served->locale, $served->name, $served->locale->toLanguageTag(), $url, $isCurrent);
            }
        }

        return $links;
    }

    /**
     * The path of the page being read, with its query but nothing that forces a language: where to come back once a
     * language is chosen.
     */
    public function current(Request $request): string
    {
        $query = http_build_query($this->query($request), '', '&', \PHP_QUERY_RFC3986);

        return $request->getBaseUrl().$request->getPathInfo().('' === $query ? '' : '?'.$query);
    }

    /**
     * @return array<string, mixed>|null null when the page does not exist in the language
     */
    private function parameters(Request $request, Locale $locale): ?array
    {
        $parameters = [];
        $given = $request->attributes->get('_route_params');

        foreach (\is_array($given) ? $given : [] as $name => $value) {
            if ('_locale' !== $name && '_canonical_route' !== $name) {
                $parameters[(string) $name] = $value;
            }
        }

        $route = self::route($request);

        if (null === $route) {
            return $parameters;
        }

        foreach ($this->translators as $translator) {
            $parameters = $translator->translate($route, $parameters, $locale);

            if (null === $parameters) {
                return null;
            }
        }

        return $parameters;
    }

    /**
     * @param array<string, mixed> $parameters
     */
    private function address(Request $request, ServedLocale $served, array $parameters): ?string
    {
        $route = self::route($request);

        if (null === $route) {
            return null;
        }

        $localized = [...$parameters, '_locale' => $served->locale->value];

        try {
            // A route that takes no locale gets it as a query parameter: its address is the same in every language.
            parse_str(explode('?', $this->urls->generate($route, $localized), 2)[1] ?? '', $extra);
            $isLocalized = !isset($extra['_locale']);

            if (!$isLocalized && (null === $served->host || self::namesLocale($request))) {
                return null;
            }

            $url = $this->urls->generate($route, [...$isLocalized ? $localized : $parameters, '_query' => $this->query($request)]);
        } catch (RoutingException) {
            return null;
        }

        // The router gives an empty address, rather than an exception, when `strict_requirements` is false.
        return '' === $url ? null : self::onHost($url, $request, $served->host);
    }

    private static function onHost(string $url, Request $request, ?string $host): string
    {
        // A route with a host of its own gives an address without a scheme, which the form that posts a choice needs.
        if (str_starts_with($url, '//')) {
            return $request->getScheme().':'.$url;
        }

        // One with a scheme of its own gives a whole address.
        if (null === $host || $request->getHost() === $host || !str_starts_with($url, '/')) {
            return $url;
        }

        $port = $request->getPort();
        $isUsual = null === $port || (int) $port === ($request->isSecure() ? 443 : 80);

        return $request->getScheme().'://'.$host.($isUsual ? '' : ':'.$port).$url;
    }

    /**
     * Whether the route says its language, in its path or as a default.
     */
    private static function namesLocale(Request $request): bool
    {
        $given = $request->attributes->get('_route_params');

        return \is_array($given) && isset($given['_locale']);
    }

    private static function route(Request $request): ?string
    {
        $route = $request->attributes->get('_route');

        return \is_string($route) ? $route : null;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function query(Request $request): array
    {
        return array_diff_key($request->query->all(), self::DROPPED);
    }
}

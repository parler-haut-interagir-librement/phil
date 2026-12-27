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
    /** The `hreflang` of the address for the languages the site does not serve. */
    public const string X_DEFAULT = 'x-default';

    /** The query parameters that force a language, which an address in another one must not carry along. */
    private const array DROPPED = ['_locale' => true, 'ui_locales' => true];

    /**
     * @param iterable<LocalizedRouteParameters> $translators
     * @param array<string, string>              $neutral     `phil_locale.x_default`: the route without a language, by the
     *                                                        route that has one
     */
    public function __construct(
        private SiteLocales $locales,
        private UrlGeneratorInterface $urls,
        private iterable $translators = [],
        private array $neutral = [],
    ) {
    }

    /**
     * One link per language the page exists in, in the order of the configuration. A route that names its language and has
     * no address in another one does not exist in it: posting a choice would bring the same page back.
     *
     * The address without a language is in none of them: it links to each.
     *
     * @return list<LocaleLink>
     */
    public function of(Request $request): array
    {
        $links = [];
        $namesLocale = $this->namesLocale($request);
        $isNeutral = $this->isNeutral($request);

        foreach ($this->locales->all() as $served) {
            $parameters = $this->parameters($request, $served->locale);

            if (null === $parameters) {
                continue;
            }

            $url = $this->address($request, $served, $parameters, $this->query($request));
            $isCurrent = !$isNeutral && $request->getLocale() === $served->locale->value;

            if (null !== $url || $isCurrent || !$namesLocale) {
                $links[] = new LocaleLink($served->locale, $served->name, $served->locale->toLanguageTag(), $url, $isCurrent);
            }
        }

        return $links;
    }

    /**
     * The annotations search engines read: the whole address of each version of the page, itself included, by language tag,
     * and that of the address without a language as `x-default`. Every version gives the same list, without which the
     * engines ignore it.
     *
     * Empty for a page that has one version, or the same address in every language, and for a page read in a language it
     * does not exist in.
     *
     * @param list<string> $query the parameters of the query that make a page of its own, such as `page`; the others,
     *                            which only follow a visitor, are left out
     *
     * @return array<string, string>
     */
    public function alternates(Request $request, array $query = []): array
    {
        $kept = array_intersect_key($this->query($request), array_flip($query));
        $alternates = [];
        $isListed = $this->isNeutral($request);

        foreach ($this->locales->all() as $served) {
            $parameters = $this->parameters($request, $served->locale);
            $url = null === $parameters ? null : $this->address($request, $served, $parameters, $kept);

            if (null !== $url) {
                $alternates[$served->locale->toLanguageTag()] = $this->absolute($url, $request);
                $isListed = $isListed || $request->getLocale() === $served->locale->value;
            }
        }

        if (!$isListed || \count($alternates) < 2) {
            return [];
        }

        $neutral = $this->neutralAddress($request, $kept);

        return null === $neutral ? $alternates : [...$alternates, self::X_DEFAULT => $neutral];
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

        $route = $this->route($request);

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
     * @param array<string, mixed>    $parameters
     * @param array<array-key, mixed> $query
     */
    private function address(Request $request, ServedLocale $served, array $parameters, array $query): ?string
    {
        $route = $this->route($request);

        if (null === $route) {
            return null;
        }

        $localized = [...$parameters, '_locale' => $served->locale->value];

        try {
            // A route that takes no locale gets it as a query parameter: its address is the same in every language.
            parse_str(explode('?', $this->urls->generate($route, $localized))[1] ?? '', $extra);
            $isLocalized = !isset($extra['_locale']);

            if (!$isLocalized && (null === $served->host || $this->namesLocale($request))) {
                return null;
            }

            $url = $this->urls->generate($route, [...$isLocalized ? $localized : $parameters, '_query' => $query]);
        } catch (RoutingException) {
            return null;
        }

        // The router gives an empty address, rather than an exception, when `strict_requirements` is false.
        return '' === $url ? null : $this->onHost($url, $request, $served->host);
    }

    /**
     * The address without a language, the same whichever version is read: its parameters are those of the default locale,
     * and so is its host.
     *
     * @param array<array-key, mixed> $query
     */
    private function neutralAddress(Request $request, array $query): ?string
    {
        $neutral = $this->neutral[$this->route($request) ?? ''] ?? null;
        $parameters = null === $neutral ? null : $this->parameters($request, $this->locales->default->locale);

        if (null === $neutral || null === $parameters) {
            return null;
        }

        try {
            $url = $this->urls->generate($neutral, [...$parameters, '_query' => $query]);
        } catch (RoutingException) {
            return null;
        }

        return '' === $url ? null : $this->absolute($this->onHost($url, $request, $this->locales->default->host), $request);
    }

    private function absolute(string $url, Request $request): string
    {
        return str_starts_with($url, '/') ? $request->getSchemeAndHttpHost().$url : $url;
    }

    private function onHost(string $url, Request $request, ?string $host): string
    {
        // A route with a host of its own gives an address without a scheme, which the form that posts a choice needs.
        if (str_starts_with($url, '//')) {
            return $request->getScheme().':'.$url;
        }

        if (null === $host || $request->getHost() === $host) {
            return $url;
        }

        // One with a scheme of its own gives a whole address, on the host of the request.
        if (!str_starts_with($url, '/')) {
            return preg_replace('#^(https?://)'.preg_quote($request->getHost(), '#').'(?=[:/])#', '${1}'.$host, $url) ?? $url;
        }

        $port = $request->getPort();
        $isUsual = null === $port || (int) $port === ($request->isSecure() ? 443 : 80);

        return $request->getScheme().'://'.$host.($isUsual ? '' : ':'.$port).$url;
    }

    /**
     * Whether the route says its language, in its path or as a default.
     */
    private function namesLocale(Request $request): bool
    {
        $given = $request->attributes->get('_route_params');

        return \is_array($given) && isset($given['_locale']);
    }

    /**
     * The route of the page; on the address without a language, the one that has a language.
     */
    private function route(Request $request): ?string
    {
        $route = $request->attributes->get('_route');

        if (!\is_string($route)) {
            return null;
        }

        $localized = array_search($route, $this->neutral, true);

        return \is_string($localized) ? $localized : $route;
    }

    private function isNeutral(Request $request): bool
    {
        return \in_array($request->attributes->get('_route'), $this->neutral, true);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function query(Request $request): array
    {
        return array_diff_key($request->query->all(), self::DROPPED);
    }
}

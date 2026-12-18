<?php

declare(strict_types=1);

namespace Phil\GeoBundle\Infrastructure\Http;

use Phil\Geo\Exception\GeoException;
use Phil\Geo\Geocoding\IpLocator;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;

/**
 * The country of the visitor, its ISO 3166-1 alpha-2 code, from the IP address of the request through the IP locator:
 * to choose a currency, a language or the rules that apply, never to locate the visitor more closely. The address is
 * read from `Request::getClientIp()`, which trusts only the proxies the application trusts, and kept nowhere; the code
 * is kept on the request, so a page asks the locator once.
 *
 * Null when the address is unknown, private or reserved, or the locator fails: a country is a hint, never a reason to
 * refuse a page.
 */
final readonly class VisitorCountry
{
    public const string ATTRIBUTE = '_phil_geo_visitor_country';

    public function __construct(
        private IpLocator $locator,
        private RequestStack $requests,
    ) {
    }

    /**
     * The country of the main request's visitor; null outside a request.
     */
    public function current(): ?string
    {
        $request = $this->requests->getMainRequest();

        return $request instanceof Request ? $this->of($request) : null;
    }

    public function of(Request $request): ?string
    {
        if ($request->attributes->has(self::ATTRIBUTE)) {
            $kept = $request->attributes->get(self::ATTRIBUTE);

            return \is_string($kept) ? $kept : null;
        }

        $ip = $request->getClientIp();

        try {
            $country = null === $ip ? null : $this->locator->locate($ip)?->countryCode;
        } catch (GeoException) {
            $country = null;
        }

        $request->attributes->set(self::ATTRIBUTE, $country);

        return $country;
    }
}

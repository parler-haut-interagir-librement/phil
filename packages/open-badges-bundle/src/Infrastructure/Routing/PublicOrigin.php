<?php

declare(strict_types=1);

namespace Phil\OpenBadgesBundle\Infrastructure\Routing;

use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;

/**
 * The addresses that are signed in a credential or printed on paper, generated while the router's context names the
 * canonical origin of the site — its scheme, host and port —, whatever `Host` the request carried: that origin is
 * `phil_open_badges.public_origin` or, without it, the one of the issuer's identifier. The base path of the application
 * and the router's parameters, such as `_locale`, are kept, and the router's own context is given back at once.
 */
final readonly class PublicOrigin
{
    public const string OPTION = 'phil_open_badges.public_origin';

    /**
     * @param string      $issuer the issuer's identifier, the absolute URL its profile is served at
     * @param string|null $origin the origin configured; null, or the empty string of an unset environment variable, for
     *                            the issuer's
     */
    public function __construct(
        private UrlGeneratorInterface $urls,
        private string $issuer,
        private ?string $origin = null,
        private bool $allowLocalhost = false,
    ) {
    }

    /**
     * The origin configured, read by `phil/url`; null when there is none.
     *
     * @throws InvalidConfigurationException when it is not an origin: no web address, or one with a path, a query or a
     *                                       fragment
     */
    public static function read(?string $origin, bool $allowLocalhost): ?Url
    {
        if (null === $origin || '' === $origin) {
            return null;
        }

        try {
            $url = Url::fromString($origin, $allowLocalhost);
        } catch (InvalidUrl $invalidUrl) {
            throw new InvalidConfigurationException(\sprintf('%s: %s', self::OPTION, $invalidUrl->getMessage()), 0, $invalidUrl);
        }

        if ('/' !== $url->path || null !== $url->query || null !== $url->fragment) {
            throw new InvalidConfigurationException(\sprintf('%s: an origin is a scheme, a host and a port, without path, query or fragment, such as https://example.org.', self::OPTION));
        }

        return $url;
    }

    /**
     * The absolute URL of the route on the canonical origin.
     *
     * @param array<string, string> $parameters
     */
    public function url(string $route, array $parameters): string
    {
        $origin = self::read($this->origin, $this->allowLocalhost) ?? Url::fromString($this->issuer, $this->allowLocalhost);
        $current = $this->urls->getContext();
        $canonical = new RequestContext($current->getBaseUrl(), 'GET', $origin->host, $origin->scheme, 'http' === $origin->scheme ? $origin->port ?? 80 : 80, 'https' === $origin->scheme ? $origin->port ?? 443 : 443);
        $canonical->setParameters($current->getParameters());

        $this->urls->setContext($canonical);

        try {
            return $this->urls->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
        } finally {
            $this->urls->setContext($current);
        }
    }
}

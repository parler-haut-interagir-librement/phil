<?php

declare(strict_types=1);

namespace Phil\DigitalDownloadsBundle\Infrastructure\Routing;

use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;

/**
 * The links of the emails, which carry a secret, generated while the router's context names `pages.public_origin` — its
 * scheme, host and port —, whatever `Host` the request carried. The base path of the application and the router's
 * parameters, such as `_locale`, are kept, and the router's own context is given back at once.
 *
 * Without that option, the links take the host of the request, which `framework.trusted_hosts` must then bound: the
 * bundle refuses to boot in the `prod` environment when neither is set.
 */
final readonly class PublicOrigin
{
    public const string OPTION = 'phil_digital_downloads.pages.public_origin';

    public const string PARAMETER = 'phil_digital_downloads.public_origin';

    /**
     * @param string|null $origin the origin configured; null, or the empty string of an unset environment variable, for
     *                            the router's
     */
    public function __construct(
        private UrlGeneratorInterface $urls,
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
     * @param array<string> $trustedHosts the patterns of `framework.trusted_hosts`, as `Request::getTrustedHosts()` gives
     *                                    them
     *
     * @throws InvalidConfigurationException when, in the `prod` environment, the links would take any host a request names
     */
    public static function assertBound(?Url $origin, string $environment, array $trustedHosts): void
    {
        if (!$origin instanceof Url && [] === $trustedHosts && 'prod' === $environment) {
            throw new InvalidConfigurationException(\sprintf('The secret links sent by email would take the host of the request: set "%s" to the canonical address of the site, or list the hosts it answers in framework.trusted_hosts.', self::OPTION));
        }
    }

    /**
     * The absolute URL of the route, for an email.
     *
     * @param array<string, string> $parameters
     */
    public function url(string $route, array $parameters): string
    {
        $origin = self::read($this->origin, $this->allowLocalhost);

        if (!$origin instanceof Url) {
            return $this->urls->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
        }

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

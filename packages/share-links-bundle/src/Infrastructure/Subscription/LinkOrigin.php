<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Infrastructure\Subscription;

use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The origin of the links the emails of a subscription carry: `subscriptions.public_origin`, the canonical address of
 * the site, so that the `Host` header of the request that subscribes never chooses where the token of the
 * confirmation, or the address of the shared page, goes. The route gives the path, base path of the application
 * included, and the origin the rest. Without it, a link takes the router's host, the
 * request's, which `framework.trusted_hosts` must then bound: the bundle refuses to boot in the `prod` environment
 * when neither is set.
 *
 * The origin is read by `phil/url`: an `http` or `https` address, a host name — no IP address —, no user, and no path,
 * query or fragment. `localhost` is accepted only in debug mode.
 */
final readonly class LinkOrigin
{
    public const string PARAMETER = 'phil_share_links.public_origin';

    private const string OPTION = 'phil_share_links.subscriptions.public_origin';

    /**
     * The origin, without the slash that ends it; null when the links take the router's host.
     */
    public ?string $origin;

    /**
     * @throws InvalidConfigurationException when the origin is not one
     */
    public function __construct(?string $origin = null, bool $allowLocalhost = false)
    {
        $this->origin = self::read($origin, $allowLocalhost);
    }

    /**
     * The origin as the links take it; null, or an empty value from the environment, stays null.
     *
     * @throws InvalidConfigurationException when it is no web address, or one with a path, a query or a fragment
     */
    public static function read(?string $origin, bool $allowLocalhost): ?string
    {
        if (null === $origin || '' === $origin) {
            return null;
        }

        try {
            $url = Url::fromString($origin, $allowLocalhost);
        } catch (InvalidUrl $invalidUrl) {
            throw new InvalidConfigurationException(\sprintf('"%s" is the canonical address of the site, such as https://example.com: %s', self::OPTION, $invalidUrl->getMessage()), previous: $invalidUrl);
        }

        if ('/' !== $url->path || null !== $url->query || null !== $url->fragment) {
            throw new InvalidConfigurationException(\sprintf('"%s" is an origin — a scheme, a host and a port — without path, query or fragment, such as https://example.com.', self::OPTION));
        }

        return rtrim($url->toString(), '/');
    }

    /**
     * Refuses to boot in the `prod` environment when the links would take the host of the request unchecked: neither
     * the origin nor `framework.trusted_hosts` is set.
     *
     * @param array<string> $trustedHosts the patterns of `framework.trusted_hosts`, as `Request::getTrustedHosts()` gives them
     *
     * @throws InvalidConfigurationException
     */
    public static function assertBound(?string $origin, string $environment, array $trustedHosts): void
    {
        if (null === $origin && [] === $trustedHosts && 'prod' === $environment) {
            throw new InvalidConfigurationException(\sprintf('The links of the subscriptions would take the host of the request: set "%s" to the canonical address of the site, or list the hosts it answers in framework.trusted_hosts.', self::OPTION));
        }
    }

    /**
     * The absolute address of a route, on the origin when there is one.
     *
     * @param array<string, string> $parameters
     */
    public function link(UrlGeneratorInterface $urls, string $route, array $parameters = []): string
    {
        if (null === $this->origin) {
            return $urls->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_URL);
        }

        return $this->origin.$urls->generate($route, $parameters, UrlGeneratorInterface::ABSOLUTE_PATH);
    }
}

<?php

declare(strict_types=1);

namespace Phil\SamlSpBundle\Infrastructure\Routing;

use Phil\Url\Exception\InvalidUrl;
use Phil\Url\Url;
use Symfony\Component\Config\Definition\Exception\InvalidConfigurationException;

/**
 * `phil_saml_sp.public_origin`, the scheme, host and port the addresses of the service provider are on. The audience and
 * the recipient an assertion must name are those addresses: taken from an unchecked `Host`, they would accept the
 * assertion the identity provider made for another service.
 */
final readonly class PublicOrigin
{
    private function __construct()
    {
    }

    /**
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
            throw new InvalidConfigurationException(\sprintf('"phil_saml_sp.public_origin" is the address of the site, such as https://example.com: %s', $invalidUrl->getMessage()), $invalidUrl->getCode(), previous: $invalidUrl);
        }

        if ('/' !== $url->path || null !== $url->query || null !== $url->fragment) {
            throw new InvalidConfigurationException('"phil_saml_sp.public_origin" is an origin — a scheme, a host and a port — without path, query or fragment, such as https://example.com.');
        }

        return $url;
    }

    /**
     * Refuses the `prod` environment when nothing bounds the host of the addresses.
     *
     * @param array<string> $trustedHosts the patterns of `framework.trusted_hosts`, as `Request::getTrustedHosts()` gives them
     *
     * @throws InvalidConfigurationException
     */
    public static function assertBound(?Url $origin, string $environment, array $trustedHosts): void
    {
        if (!$origin instanceof Url && [] === $trustedHosts && 'prod' === $environment) {
            throw new InvalidConfigurationException('The audience and the recipient of the SAML assertions would follow the Host header of the request: set "phil_saml_sp.public_origin" to the address of the site, or list the hosts it answers in framework.trusted_hosts.');
        }
    }
}

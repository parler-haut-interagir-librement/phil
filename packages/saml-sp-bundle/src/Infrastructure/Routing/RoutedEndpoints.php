<?php

declare(strict_types=1);

namespace Phil\SamlSpBundle\Infrastructure\Routing;

use Override;
use Phil\SamlSpBundle\Application\Contract\EndpointUrls;
use Phil\Url\Url;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Routing\RequestContext;

/**
 * The addresses of the routes of the bundle, absolute, on `public_origin` when it is set, on the host of the router's
 * context otherwise; the base path and the parameters of that context are kept. They are read by phil/url: `localhost`
 * only when the configuration allows it, in development.
 */
final readonly class RoutedEndpoints implements EndpointUrls
{
    public const string METADATA = 'phil_saml_sp_metadata';

    public const string LOGIN = 'phil_saml_sp_login';

    public const string ACS = 'phil_saml_sp_acs';

    public const string SLO = 'phil_saml_sp_slo';

    public function __construct(private UrlGeneratorInterface $router, private bool $allowLocalhost = false, private ?string $publicOrigin = null)
    {
    }

    #[Override]
    public function metadata(string $identityProvider): Url
    {
        return $this->url(self::METADATA, $identityProvider);
    }

    #[Override]
    public function assertionConsumerService(string $identityProvider): Url
    {
        return $this->url(self::ACS, $identityProvider);
    }

    #[Override]
    public function singleLogoutService(string $identityProvider): Url
    {
        return $this->url(self::SLO, $identityProvider);
    }

    private function url(string $route, string $identityProvider): Url
    {
        $origin = PublicOrigin::read($this->publicOrigin, $this->allowLocalhost);
        $current = $this->router->getContext();

        if ($origin instanceof Url) {
            $this->router->setContext($this->on($origin, $current));
        }

        try {
            $address = $this->router->generate($route, ['idp' => $identityProvider], UrlGeneratorInterface::ABSOLUTE_URL);
        } finally {
            $this->router->setContext($current);
        }

        return Url::fromString($address, $this->allowLocalhost);
    }

    private function on(Url $origin, RequestContext $current): RequestContext
    {
        $context = clone $current;
        $context->setHost($origin->host);
        $context->setScheme($origin->scheme);
        $context->setHttpPort($origin->port ?? 80);
        $context->setHttpsPort($origin->port ?? 443);

        return $context;
    }
}

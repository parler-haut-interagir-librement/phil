<?php

declare(strict_types=1);

namespace Phil\NewsletterBundle\Application;

use Phil\NewsletterBundle\Application\Exception\SiteWithoutBaseUrl;
use Phil\NewsletterBundle\Domain\ValueObject\Site;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

/**
 * The absolute addresses of the newsletter's pages, written into messages a worker sends without a request: each
 * site's base address, from the configuration, before the path of the bundle's routes. A site without a base address is
 * refused: the router's own context would send its subscribers, with their signed links, to another host.
 */
final readonly class NewsletterUrls
{
    public const string CONFIRM = 'phil_newsletter_confirm';

    public const string UNSUBSCRIBE = 'phil_newsletter_unsubscribe';

    public const string PREFERENCES = 'phil_newsletter_preferences';

    public const string CLICK = 'phil_newsletter_click';

    public const string STAY = 'phil_newsletter_stay';

    /**
     * @param array<string, string> $baseUrls each site's base address, `https://example.com`, by site key
     */
    public function __construct(
        private UrlGeneratorInterface $router,
        private array $baseUrls = [],
    ) {
    }

    /**
     * @throws SiteWithoutBaseUrl when the site has no base address
     */
    public function to(string $route, string $token, Site $site): string
    {
        return $this->baseUrl($site).$this->router->generate($route, ['token' => $token], UrlGeneratorInterface::ABSOLUTE_PATH);
    }

    /**
     * The base address of a site, without a slash at its end.
     *
     * @throws SiteWithoutBaseUrl when the site has none, or an environment variable leaves it blank
     */
    public function baseUrl(Site $site): string
    {
        $base = rtrim($this->baseUrls[$site->key] ?? '', '/');

        return '' === $base ? throw SiteWithoutBaseUrl::of($site) : $base;
    }
}

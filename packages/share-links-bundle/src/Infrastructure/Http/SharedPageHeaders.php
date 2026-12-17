<?php

declare(strict_types=1);

namespace Phil\ShareLinksBundle\Infrastructure\Http;

use Phil\ShareLinks\ResponseHeaders;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Sends the headers of a shared page on every response of the bundle's routes, the application's page of a shared
 * resource included: kept out of search engines and shared caches, and no `Referer` that would carry the token to the
 * sites the page links to.
 */
final readonly class SharedPageHeaders
{
    public const string ROUTE_PREFIX = 'phil_share_links_';

    public function onResponse(ResponseEvent $event): void
    {
        $route = $event->getRequest()->attributes->get('_route');
        if (!\is_string($route) || !str_starts_with($route, self::ROUTE_PREFIX)) {
            return;
        }

        foreach (ResponseHeaders::HEADERS as $name => $value) {
            $event->getResponse()->headers->set($name, $value);
        }
    }
}

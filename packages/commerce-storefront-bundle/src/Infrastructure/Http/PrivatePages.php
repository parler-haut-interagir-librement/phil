<?php

declare(strict_types=1);

namespace Phil\CommerceStorefrontBundle\Infrastructure\Http;

use Symfony\Component\HttpKernel\Event\ResponseEvent;

/**
 * Marks the pages of a person's cart, checkout and account private and never stored by a cache, whatever a
 * template or a listener set: the routes carry the default `_phil_storefront_private`.
 */
final readonly class PrivatePages
{
    public const string ROUTE_DEFAULT = '_phil_storefront_private';

    public function __invoke(ResponseEvent $event): void
    {
        if (true !== $event->getRequest()->attributes->get(self::ROUTE_DEFAULT)) {
            return;
        }

        $headers = $event->getResponse()->headers;
        $headers->set('Cache-Control', 'private, no-store');
        if (!$headers->has('Referrer-Policy')) {
            $headers->set('Referrer-Policy', 'same-origin');
        }

        $headers->set('X-Robots-Tag', 'noindex');
    }
}

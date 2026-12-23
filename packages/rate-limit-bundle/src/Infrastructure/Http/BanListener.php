<?php

declare(strict_types=1);

namespace Phil\RateLimitBundle\Infrastructure\Http;

use Phil\RateLimitBundle\Application\Banishment;
use Phil\RateLimitBundle\Application\Exception\RateLimitUnavailable;
use Phil\RateLimitBundle\Application\Exception\TooManyRequests;
use Symfony\Component\HttpKernel\Event\RequestEvent;

/**
 * Refuses the main request of a banned key on `kernel.request`, after the router and before the firewall, so that a
 * banned client costs neither an authentication nor a controller. The responder answers the refusal.
 */
final readonly class BanListener
{
    /** After the router (32), which `ip_route` reads the route of, and before the firewall (8). */
    public const int PRIORITY = 12;

    public function __construct(
        private Banishment $banishment,
    ) {
    }

    /**
     * @throws TooManyRequests      while the request's key is banned
     * @throws RateLimitUnavailable when the ban cannot be read and the penalty limiter refuses what it cannot count
     */
    public function onKernelRequest(RequestEvent $event): void
    {
        if ($event->isMainRequest()) {
            $this->banishment->check($event->getRequest());
        }
    }
}

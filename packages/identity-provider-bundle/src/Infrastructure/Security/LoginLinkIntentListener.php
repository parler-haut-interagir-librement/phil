<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\Security;

use Phil\IdentityProviderBundle\Infrastructure\Http\LoginLinkController;
use Phil\IdentityProviderBundle\Infrastructure\Http\Pages;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

/**
 * Checks, before the firewall, that the POST of a sign-in link comes from the confirmation page of this session: its
 * form carries a CSRF token of the session. Without it, another site could post a link of its own account from the
 * victim's browser and sign the victim in to it (login CSRF). The listener runs after the router, which names the
 * route, and before the firewall, whose `login_link` authenticator consumes the link: a refused POST leaves it unused.
 */
final readonly class LoginLinkIntentListener
{
    /** After the router (32), before the firewall (8). */
    public const int PRIORITY = 16;

    public function __construct(
        private Pages $pages,
    ) {
    }

    /**
     * @throws AccessDeniedHttpException when the token of the session is missing or does not match
     */
    public function onRequest(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (LoginLinkController::CHECK === $request->attributes->get('_route') && $request->isMethod('POST')) {
            $this->pages->checkCsrf($request, LoginLinkController::CSRF_ID);
        }
    }
}

<?php

declare(strict_types=1);

namespace Phil\SamlSpBundle\Infrastructure\Security;

use Phil\SamlSpBundle\Application\Exception\SamlSessionExpired;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Http\Event\CheckRefreshedUserEvent;
use Symfony\Component\Security\Http\Event\TokenDeauthenticatedEvent;

/**
 * Ends the session of the application when the one of the identity provider ends, at the `SessionNotOnOrAfter` of the
 * assertion; a sign-in without one is left alone. No logout request is sent: that session is already over there.
 */
final readonly class SessionEndListener
{
    public function __construct(private ClockInterface $clock)
    {
    }

    public function onRefresh(CheckRefreshedUserEvent $event): void
    {
        $token = $event->getToken();
        $end = $token->hasAttribute(SamlAttributes::SESSION_END) ? $token->getAttribute(SamlAttributes::SESSION_END) : null;

        if (\is_int($end) && $this->clock->now()->getTimestamp() >= $end) {
            $event->setUserChanged(true, new SamlSessionExpired());
        }
    }

    public function onDeauthenticated(TokenDeauthenticatedEvent $event): void
    {
        $request = $event->getRequest();

        if ($event->getException() instanceof SamlSessionExpired && $request->hasSession()) {
            $request->getSession()->invalidate();
        }
    }
}

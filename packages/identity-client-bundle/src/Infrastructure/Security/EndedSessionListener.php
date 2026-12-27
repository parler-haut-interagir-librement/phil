<?php

declare(strict_types=1);

namespace Phil\IdentityClientBundle\Infrastructure\Security;

use Phil\IdentityClientBundle\Application\Event\LocalSessionEnded;
use Phil\IdentityClientBundle\Application\Event\LocalSessionEndReason;
use Phil\IdentityClientBundle\Application\Exception\AssuranceLevelNotReachedException;
use Phil\IdentityClientBundle\Application\Exception\DelegatedSignInRefusedException;
use Phil\IdentityClientBundle\Application\Exception\SessionLifetimeExceededException;
use Phil\IdentityClientBundle\Application\Exception\SessionPredatesReplayFloorException;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Component\Security\Http\Event\TokenDeauthenticatedEvent;
use Symfony\Component\Security\Http\Exception\OidcSessionEndedException;

/**
 * Destroys the local session of a sign-in the provider ended, the cap expired, the required assurance level or the
 * replay floor no longer admits, whatever else that session held.
 */
final readonly class EndedSessionListener
{
    public function __construct(
        private EventDispatcherInterface $dispatcher,
    ) {
    }

    public function __invoke(TokenDeauthenticatedEvent $event): void
    {
        $reason = $this->reason($event->getException());
        if (!$reason instanceof LocalSessionEndReason) {
            return;
        }

        $request = $event->getRequest();
        if ($request->hasSession()) {
            $request->getSession()->invalidate();
        }

        $token = $event->getOriginalToken();
        while ($token instanceof SwitchUserToken) {
            $token = $token->getOriginalToken();
        }

        $this->dispatcher->dispatch(new LocalSessionEnded($token->getUserIdentifier(), TokenAttribute::string($token, TokenAttribute::PROVIDER_SESSION), $reason));
    }

    private function reason(?AuthenticationException $exception): ?LocalSessionEndReason
    {
        return match (true) {
            $exception instanceof OidcSessionEndedException => LocalSessionEndReason::ProviderLogout,
            $exception instanceof SessionLifetimeExceededException => LocalSessionEndReason::LifetimeExceeded,
            $exception instanceof AssuranceLevelNotReachedException => LocalSessionEndReason::AssuranceNotReached,
            $exception instanceof SessionPredatesReplayFloorException => LocalSessionEndReason::ReplayFloor,
            $exception instanceof DelegatedSignInRefusedException => LocalSessionEndReason::DelegationRefused,
            default => null,
        };
    }
}

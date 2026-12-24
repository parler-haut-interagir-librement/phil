<?php

declare(strict_types=1);

namespace Phil\SamlSpBundle\Infrastructure\Security;

use Phil\SamlSp\Attribute\SamlIdentity;
use Phil\SamlSpBundle\Application\Event\SamlLoginSucceeded;
use Psr\EventDispatcher\EventDispatcherInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

/**
 * Announces `SamlLoginSucceeded` once Symfony accepted the sign-in: a `UserChecker` may refuse a person whom the identity
 * provider signed in.
 */
final readonly class LoginSuccessListener
{
    public function __construct(private EventDispatcherInterface $events)
    {
    }

    public function __invoke(LoginSuccessEvent $event): void
    {
        $passport = $event->getPassport();
        $identityProvider = $passport->getAttribute(SamlAttributes::IDENTITY_PROVIDER);
        $identity = $passport->getAttribute(SamlAttributes::IDENTITY);

        if (\is_string($identityProvider) && $identity instanceof SamlIdentity) {
            $this->events->dispatch(new SamlLoginSucceeded($identityProvider, $identity, $event->getUser()));
        }
    }
}

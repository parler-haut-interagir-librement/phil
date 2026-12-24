<?php

declare(strict_types=1);

namespace Phil\IdentityClientBundle\Infrastructure\Saml;

use Phil\IdentityClientBundle\Infrastructure\Security\TokenAttribute;
use Phil\SamlSp\Attribute\SamlIdentity;
use Phil\SamlSpBundle\Infrastructure\Security\SamlAttributes;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Http\Event\AuthenticationTokenCreatedEvent;

/**
 * Dates the sign-ins of `phil/saml-sp-bundle`, for the session cap and for the assurance levels bound to an age.
 */
final readonly class SamlSignInListener
{
    public function __construct(
        private ClockInterface $clock,
    ) {
    }

    public function __invoke(AuthenticationTokenCreatedEvent $event): void
    {
        $identity = $event->getPassport()->getAttribute(SamlAttributes::IDENTITY);
        if (!$identity instanceof SamlIdentity) {
            return;
        }

        $now = $this->clock->now()->getTimestamp();
        $token = $event->getAuthenticatedToken();
        $token->setAttribute(TokenAttribute::SAML_SIGNED_IN_AT, $now);
        $token->setAttribute(TokenAttribute::AUTHENTICATED_AT, min($identity->authnInstant->getTimestamp(), $now));
    }
}

<?php

declare(strict_types=1);

namespace Phil\IdentityClientBundle\Infrastructure\Security;

use Phil\IdentityClientBundle\Application\Elevation\AssuranceLevel;
use Phil\IdentityClientBundle\Application\Elevation\AssuranceLevels;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Authentication\Token\AbstractToken;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

/**
 * Whether the authentication a security token records satisfies an assurance level.
 */
final readonly class AssuranceEvaluator
{
    public function __construct(
        private AssuranceLevels $levels,
        private ClockInterface $clock,
    ) {
    }

    public function isSatisfied(AssuranceLevel $level, TokenInterface $token): bool
    {
        if (!$this->levels->reaches($level, TokenAttribute::string($token, TokenAttribute::ASSURANCE))) {
            return false;
        }

        if (null === $level->maxAge) {
            return true;
        }

        $authenticatedAt = $this->authenticatedAt($token);

        return null !== $authenticatedAt && $this->clock->now()->getTimestamp() - $authenticatedAt <= $level->maxAge;
    }

    /**
     * A session of a provider is judged on the instant the provider states: Symfony dates the proof of a sign-in
     * without `auth_time` from the sign-in itself, which a provider can answer in silence from an old session.
     */
    private function authenticatedAt(TokenInterface $token): ?int
    {
        if ($token->hasAttribute(TokenAttribute::SESSION_STARTED_AT) || $token->hasAttribute(TokenAttribute::SAML_SIGNED_IN_AT)) {
            return TokenAttribute::integer($token, TokenAttribute::AUTHENTICATED_AT);
        }

        $proofs = $token instanceof AbstractToken ? $token->getAuthenticationProofs() : [];

        return [] === $proofs ? null : max($proofs);
    }
}

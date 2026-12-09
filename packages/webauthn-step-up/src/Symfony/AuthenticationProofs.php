<?php

declare(strict_types=1);

namespace Phil\WebauthnStepUp\Symfony;

use Phil\WebauthnStepUp\Confirmation;
use Symfony\Component\Security\Core\Authentication\AuthenticationMethod;
use Symfony\Component\Security\Core\Authentication\Token\TokenInterface;

/**
 * Records a passkey confirmation as an authentication proof of the Symfony token (RFC 8176 methods), so that
 * `IS_AUTHENTICATED_RECENTLY` and `IS_AUTHENTICATED_VERY_RECENTLY` hold for the whole site after it, as a sudo mode
 * does: a key held (`hwk`, or `swk` for a passkey synced between devices), the user present (`user`), and verified,
 * which makes two factors (`mfa`). Proofs the token already holds stay, the newer time winning.
 */
final class AuthenticationProofs
{
    private function __construct()
    {
    }

    /**
     * @return bool whether the token keeps proofs; a token without `setAuthenticationProofs()` keeps none until
     *              Symfony 9
     */
    public static function record(TokenInterface $token, Confirmation $confirmation): bool
    {
        if (!method_exists($token, 'setAuthenticationProofs') || !method_exists($token, 'getAuthenticationProofs')) {
            return false;
        }

        $key = $confirmation->backedUp ? AuthenticationMethod::SOFTWARE_KEY : AuthenticationMethod::HARDWARE_KEY;
        /** @var array<string, int> $proofs */
        $proofs = $token->getAuthenticationProofs();

        foreach ([$key, AuthenticationMethod::USER_PRESENCE, AuthenticationMethod::MULTIPLE_FACTORS] as $method) {
            $proofs[$method] = max($proofs[$method] ?? $confirmation->confirmedAt, $confirmation->confirmedAt);
        }

        $token->setAuthenticationProofs($proofs);

        return true;
    }
}

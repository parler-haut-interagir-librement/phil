<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application;

/**
 * A sign-in sent to Apple and waiting for its answer: the nonce its ID token must carry, the redirect URI the exchange
 * of the code repeats, when it started, and the SHA-256 of the browser cookie it is bound to.
 */
final readonly class SignInAttempt
{
    public function __construct(
        public string $nonce,
        public string $redirectUri,
        public int $startedAt,
        public string $browser,
    ) {
    }
}

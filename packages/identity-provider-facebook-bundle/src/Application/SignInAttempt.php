<?php

declare(strict_types=1);

namespace Phil\IdentityProviderFacebookBundle\Application;

/**
 * A sign-in sent to Facebook and waiting for its answer: the PKCE verifier its code is exchanged with, the redirect URI
 * the exchange repeats, and when it started.
 */
final readonly class SignInAttempt
{
    public function __construct(
        public string $codeVerifier,
        public string $redirectUri,
        public int $startedAt,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application;

/**
 * Where a sign-in sends the person — Apple's authorization endpoint with its parameters — and the value of the browser
 * cookie the sign-in is bound to, which the answer must come back with.
 */
final readonly class AppleRedirect
{
    public function __construct(
        public string $url,
        public string $browser,
    ) {
    }
}

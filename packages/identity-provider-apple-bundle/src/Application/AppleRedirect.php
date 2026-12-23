<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application;

/**
 * Where a sign-in sends the person — Apple's authorization endpoint with its parameters —, the value of the browser
 * cookie the sign-in is bound to and its state, which the answer must both come back with.
 */
final readonly class AppleRedirect
{
    public function __construct(
        public string $url,
        public string $browser,
        public string $state,
    ) {
    }
}

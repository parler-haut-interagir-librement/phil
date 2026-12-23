<?php

declare(strict_types=1);

namespace Phil\IdentityProviderGoogleBundle\Application;

/**
 * Where a sign-in sends the person — Google's authorization endpoint with its parameters — and its state.
 */
final readonly class GoogleRedirect
{
    public function __construct(
        public string $url,
        public string $state,
    ) {
    }
}

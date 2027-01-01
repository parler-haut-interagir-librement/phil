<?php

declare(strict_types=1);

namespace Phil\IdentityProviderMicrosoftBundle\Application;

/**
 * Where a sign-in sends the person — Microsoft's authorization endpoint with its parameters — and its state.
 */
final readonly class MicrosoftRedirect
{
    public function __construct(
        public string $url,
        public string $state,
    ) {
    }
}

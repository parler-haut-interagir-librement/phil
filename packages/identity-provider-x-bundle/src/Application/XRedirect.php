<?php

declare(strict_types=1);

namespace Phil\IdentityProviderXBundle\Application;

/**
 * The address that sends the person to X, and the state its answer brings back.
 */
final readonly class XRedirect
{
    public function __construct(
        public string $url,
        public string $state,
    ) {
    }
}

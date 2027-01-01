<?php

declare(strict_types=1);

namespace Phil\IdentityProviderDiscordBundle\Application;

/**
 * The address that sends the person to Discord, and the state its answer brings back.
 */
final readonly class DiscordRedirect
{
    public function __construct(
        public string $url,
        public string $state,
    ) {
    }
}

<?php

declare(strict_types=1);

namespace Phil\IdentityProviderFacebookBundle\Application;

/**
 * The address that sends the person to Facebook, and the state its answer brings back.
 */
final readonly class FacebookRedirect
{
    public function __construct(
        public string $url,
        public string $state,
    ) {
    }
}

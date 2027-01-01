<?php

declare(strict_types=1);

namespace Phil\IdentityProviderMicrosoftBundle\Application\Contract;

use SensitiveParameter;

/**
 * Whom each of Microsoft's keys signs for: a key names its issuer, a template for every tenant or one tenant only.
 */
interface SigningKeyIssuers
{
    /**
     * Whether the key the header of a token names is the one that signed it, and signs for the tenant.
     */
    public function signs(#[SensitiveParameter] string $idToken, string $tenant): bool;
}

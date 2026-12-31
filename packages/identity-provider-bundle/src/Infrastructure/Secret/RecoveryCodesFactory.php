<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Infrastructure\Secret;

use Phil\IdentityProviderBundle\Domain\Security\RecoveryCodes;
use SensitiveParameter;

/**
 * Derives the key of the recovery codes from the secret when the service is made: while the container is built, the
 * secret is still the text `%kernel.secret%` or the placeholder of an environment variable.
 *
 * @internal
 */
final class RecoveryCodesFactory
{
    private const string LABEL = 'phil_identity_provider.recovery_codes';

    private function __construct()
    {
    }

    public static function create(#[SensitiveParameter] string $secret): RecoveryCodes
    {
        return new RecoveryCodes(self::key($secret));
    }

    private static function key(#[SensitiveParameter] string $secret): string
    {
        return hash_hmac('sha256', self::LABEL, $secret); // @phpstan-ignore phil.hmacSecretKey (labelled derivation; the kept hashes depend on it)
    }
}

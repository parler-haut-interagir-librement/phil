<?php

declare(strict_types=1);

namespace Phil\OpenBadges\Jwt;

use Jose\Component\Signature\Algorithm\Ed25519;
use Jose\Component\Signature\Algorithm\EdDSA;
use Jose\Component\Signature\Algorithm\RS256;
use Jose\Component\Signature\Algorithm\SignatureAlgorithm;
use Phil\OpenBadges\Exception\InvalidCredential;

/**
 * The signature algorithms of `web-token/jwt-library` a credential is verified with, by JSON Web Algorithm name: the
 * verifier chooses it from the key, never from the token, and knows only `Ed25519`, `RS256` and `EdDSA`, the name RFC
 * 9864 deprecates for Ed25519 but that the credentials already issued carry.
 *
 * @internal
 */
final class Algorithms
{
    public const string ED25519 = 'Ed25519';

    public const string LEGACY_EDDSA = 'EdDSA';

    /**
     * @throws InvalidCredential when the algorithm is none of `Ed25519`, `EdDSA` and `RS256`
     */
    public static function of(string $name): SignatureAlgorithm
    {
        return match ($name) {
            self::ED25519 => new Ed25519(),
            self::LEGACY_EDDSA => new EdDSA(), // @phpstan-ignore new.deprecatedClass (verifying only, which RFC 9864 still allows)
            'RS256' => new RS256(),
            default => throw InvalidCredential::because(\sprintf('The algorithm "%s" is not one a credential is verified with.', $name)),
        };
    }

    /**
     * Whether a token or proof signed with `$signed` is one the key of `$key` verifies: the same name, or the two names
     * of Ed25519.
     */
    public static function matches(string $key, mixed $signed): bool
    {
        return $key === $signed || self::isEd25519($key) && \is_string($signed) && self::isEd25519($signed);
    }

    private static function isEd25519(string $name): bool
    {
        return self::ED25519 === $name || self::LEGACY_EDDSA === $name;
    }
}

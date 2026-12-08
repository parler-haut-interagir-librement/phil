<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Domain\Jose;

/**
 * The signature algorithms of the provider's tokens (RFC 7518, RFC 9864) and of passkeys (their COSE identifiers,
 * RFC 9053). `none` and the HMAC algorithms are not among them: a token signed with a shared secret could be forged
 * by any client that holds it.
 */
enum SigningAlgorithm: string
{
    case RS256 = 'RS256';
    case ES256 = 'ES256';
    case Ed25519 = 'Ed25519';

    /**
     * The polymorphic name RFC 9864 deprecates in favour of `Ed25519`: still read, in tokens and keys already issued
     * and in configuration, never written.
     */
    public const string LEGACY_EDDSA = 'EdDSA';

    /**
     * The algorithm of a JOSE `alg` value, the deprecated `EdDSA` read as `Ed25519`.
     */
    public static function fromJose(string $name): ?self
    {
        return self::LEGACY_EDDSA === $name ? self::Ed25519 : self::tryFrom($name);
    }

    public static function fromCose(int $identifier): ?self
    {
        return match ($identifier) {
            -257 => self::RS256,
            -7 => self::ES256,
            -8 => self::Ed25519,
            default => null,
        };
    }

    /**
     * The COSE identifier passkeys are offered and announce: -8, the one authenticators implement, rather than the
     * -19 RFC 9864 gives Ed25519.
     */
    public function cose(): int
    {
        return match ($this) {
            self::RS256 => -257,
            self::ES256 => -7,
            self::Ed25519 => -8,
        };
    }

    public function keyType(): string
    {
        return match ($this) {
            self::RS256 => 'RSA',
            self::ES256 => 'EC',
            self::Ed25519 => 'OKP',
        };
    }
}

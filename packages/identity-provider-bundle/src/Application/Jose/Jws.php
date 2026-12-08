<?php

declare(strict_types=1);

namespace Phil\IdentityProviderBundle\Application\Jose;

use Jose\Component\Core\AlgorithmManager;
use Jose\Component\Core\JWK;
use Jose\Component\Signature\Algorithm\Ed25519;
use Jose\Component\Signature\Algorithm\EdDSA;
use Jose\Component\Signature\Algorithm\ES256;
use Jose\Component\Signature\Algorithm\RS256;
use Jose\Component\Signature\Algorithm\SignatureAlgorithm;
use Jose\Component\Signature\JWSVerifier;
use Jose\Component\Signature\Serializer\CompactSerializer;
use JsonException;
use Phil\IdentityProviderBundle\Application\Contract\Signer;
use Phil\IdentityProviderBundle\Domain\Encoding\Base64Url;
use Phil\IdentityProviderBundle\Domain\Exception\MalformedInput;
use Phil\IdentityProviderBundle\Domain\Exception\VerificationFailed;
use Phil\IdentityProviderBundle\Domain\Jose\SigningAlgorithm;
use Throwable;

/**
 * JSON Web Tokens in the compact serialization (RFC 7515, RFC 7519): written with a `Signer` — a key held in memory or
 * one a hardware module keeps —, read back by `web-token/jwt-library` with the public JSON Web Key its `kid` names.
 *
 * Before the library sees a token, the reader bounds it: at most MAX_LENGTH bytes, three parts, a header and claims
 * that are JSON objects of a bounded depth, a header that names an algorithm and a key, and no `crit` nor `b64`
 * member. The library then verifies the signature with the one algorithm of the key — `none` and HMAC are never
 * registered —, refusing a header that names another. The reader checks nothing of the claims: the expiry, the issuer
 * and the audience are the caller's.
 *
 * Tokens are written with `Ed25519`, the name RFC 9864 gives the algorithm; `EdDSA`, the name it deprecates, is still
 * read, in a header or in a key, so that the tokens and client keys issued before keep verifying.
 */
final class Jws
{
    public const int MAX_LENGTH = 8192;

    private function __construct()
    {
    }

    /**
     * A token signed by the key: the header — `alg`, `kid`, the members given, and `typ` JWT unless given —, the
     * claims, and the signature the key gives over both, in the compact serialization.
     *
     * @param array<string, mixed> $claims
     * @param array<string, mixed> $header more members of the header, such as `typ`
     */
    public static function encode(array $claims, Signer $key, array $header = []): string
    {
        $input = Base64Url::encode(self::json(['alg' => $key->algorithm->value, 'kid' => $key->kid] + $header + ['typ' => 'JWT'])).'.'.Base64Url::encode(self::json($claims));

        return $input.'.'.Base64Url::encode($key->sign($input));
    }

    /**
     * The claims of a token whose signature one of the keys verifies.
     *
     * @param callable(string): ?JWK $keys the public key of a key identifier, null when unknown
     *
     * @return array<string, mixed>
     *
     * @throws MalformedInput     when the token is not a compact JSON Web Signature
     * @throws VerificationFailed when its key is unknown, of another algorithm, or its signature does not verify
     */
    public static function decode(string $token, callable $keys): array
    {
        [$header, $claims] = self::parts($token);
        $kid = $header['kid'] ?? null;

        if (\array_key_exists('crit', $header) || \array_key_exists('b64', $header) || !\is_string($header['alg'] ?? null) || !\is_string($kid)) {
            throw MalformedInput::because('The header names an algorithm and a key, and no critical extension.');
        }

        $key = $keys($kid);

        if (!$key instanceof JWK) {
            throw VerificationFailed::because('The token names a key the provider does not publish.');
        }

        $algorithm = SigningAlgorithm::fromJose($header['alg']);
        $keyAlgorithm = $key->has('alg') && \is_string($key->get('alg')) ? SigningAlgorithm::fromJose($key->get('alg')) : null;

        if (!$algorithm instanceof SigningAlgorithm || $algorithm !== $keyAlgorithm || !self::verifies($token, $key, $header['alg'])) {
            throw VerificationFailed::because('The signature of the token does not verify.');
        }

        return $claims;
    }

    /**
     * The claims of a token, read under the same bounds, its signature NOT verified: only to learn which key to verify
     * it with, such as the client a client assertion names, never to trust a claim.
     *
     * @return array<string, mixed>
     *
     * @throws MalformedInput when the token is not a compact JSON Web Signature
     */
    public static function unverifiedClaims(string $token): array
    {
        return self::parts($token)[1];
    }

    /**
     * @return array{array<string, mixed>, array<string, mixed>} the header and the claims
     */
    private static function parts(string $token): array
    {
        if (\strlen($token) > self::MAX_LENGTH) {
            throw MalformedInput::because('The token is too long.');
        }

        $parts = explode('.', $token);

        if (3 !== \count($parts)) {
            throw MalformedInput::because('A compact JSON Web Signature has three parts.');
        }

        return [self::object(Base64Url::decode($parts[0])), self::object(Base64Url::decode($parts[1]))];
    }

    /**
     * The key loses its `alg`, already checked against the header: the library refuses an `Ed25519` key for a token
     * still signed with `EdDSA`, and the reverse.
     */
    private static function verifies(string $token, JWK $key, string $name): bool
    {
        $members = $key->all();
        unset($members['alg']);

        try {
            return new JWSVerifier(new AlgorithmManager([self::algorithm($name)]))->verifyWithKey(new CompactSerializer()->unserialize($token), new JWK($members), 0);
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * @param string $name an `alg` that `SigningAlgorithm::fromJose()` reads
     */
    private static function algorithm(string $name): SignatureAlgorithm
    {
        return match ($name) {
            SigningAlgorithm::LEGACY_EDDSA => new EdDSA(), // @phpstan-ignore new.deprecatedClass (verifying only, which RFC 9864 still allows)
            SigningAlgorithm::Ed25519->value => new Ed25519(),
            SigningAlgorithm::ES256->value => new ES256(),
            default => new RS256(),
        };
    }

    /**
     * @param array<string, mixed> $value
     */
    private static function json(array $value): string
    {
        return json_encode($value, \JSON_THROW_ON_ERROR | \JSON_UNESCAPED_SLASHES | \JSON_UNESCAPED_UNICODE);
    }

    /**
     * @return array<string, mixed>
     */
    private static function object(string $json): array
    {
        try {
            $value = json_decode($json, true, 16, \JSON_THROW_ON_ERROR | \JSON_BIGINT_AS_STRING);
        } catch (JsonException) {
            throw MalformedInput::because('A part of the token is not JSON.');
        }

        if (!\is_array($value) || array_is_list($value) && [] !== $value) {
            throw MalformedInput::because('A part of the token is a JSON object.');
        }

        /** @var array<string, mixed> $value */
        return $value;
    }
}

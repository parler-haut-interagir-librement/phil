<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application;

use Jose\Component\Core\AlgorithmManager;
use Jose\Component\Core\JWK;
use Jose\Component\Signature\Algorithm\RS256;
use Jose\Component\Signature\JWSVerifier;
use Jose\Component\Signature\Serializer\CompactSerializer;
use JsonException;
use Phil\IdentityProviderAppleBundle\Application\Exception\InvalidAppleToken;
use Phil\IdentityProviderAppleBundle\Application\Exception\KeysUnavailable;
use SodiumException;
use Throwable;

/**
 * The signature of a token Apple signed — an ID token or a notification — checked against Apple's keys, and its claims
 * read. Only `RS256` is accepted, the header must name its key (`kid`) and carry no `crit`, the token is 16 KiB at most
 * and its JSON 16 levels deep at most. The claims themselves are checked by the caller.
 */
final readonly class AppleTokenVerifier
{
    public const int MAX_LENGTH = 16_384;

    public const int MAX_DEPTH = 16;

    public function __construct(
        private AppleKeys $keys,
    ) {
    }

    /**
     * @return array<array-key, mixed> the claims of the token, its signature checked
     *
     * @throws InvalidAppleToken when the token is not one Apple signed
     * @throws KeysUnavailable   when Apple's keys cannot be read
     */
    public function verify(string $token): array
    {
        if (\strlen($token) > self::MAX_LENGTH) {
            throw InvalidAppleToken::because('The token is longer than 16 KiB.');
        }

        if (1 !== preg_match('/^([A-Za-z0-9_-]+)\.([A-Za-z0-9_-]+)\.[A-Za-z0-9_-]+$/D', $token, $parts)) {
            throw InvalidAppleToken::because('The token is not a signed JWT in the compact form.');
        }

        $header = $this->json($parts[1]);

        if ('RS256' !== ($header['alg'] ?? null)) {
            throw InvalidAppleToken::because('The token is not signed RS256.');
        }

        if (\array_key_exists('crit', $header)) {
            throw InvalidAppleToken::because('The token names critical header parameters.');
        }

        $kid = $header['kid'] ?? null;

        if (!\is_string($kid) || '' === $kid) {
            throw InvalidAppleToken::because('The token names no key.');
        }

        $key = $this->keys->find($kid);

        if (null === $key) {
            throw InvalidAppleToken::because("The token names a key Apple's set does not hold.");
        }

        try {
            $verified = new JWSVerifier(new AlgorithmManager([new RS256()]))->verifyWithKey(new CompactSerializer()->unserialize($token), new JWK($key), 0);
        } catch (Throwable $throwable) {
            throw InvalidAppleToken::because('The signature of the token could not be checked: '.$throwable->getMessage());
        }

        if (!$verified) {
            throw InvalidAppleToken::because('The signature of the token does not hold.');
        }

        return $this->json($parts[2]);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function json(string $part): array
    {
        try {
            $decoded = json_decode(sodium_base642bin($part, \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING), true, self::MAX_DEPTH, \JSON_BIGINT_AS_STRING | \JSON_THROW_ON_ERROR);
        } catch (JsonException|SodiumException) {
            $decoded = null;
        }

        if (!\is_array($decoded) || array_is_list($decoded)) {
            throw InvalidAppleToken::because('A part of the token is not a JSON object.');
        }

        return $decoded;
    }
}

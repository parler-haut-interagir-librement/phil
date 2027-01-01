<?php

declare(strict_types=1);

namespace Phil\IdentityProviderMicrosoftBundle\Infrastructure\Cache;

use Jose\Component\Core\AlgorithmManager;
use Jose\Component\Core\JWK;
use Jose\Component\Signature\Algorithm\RS256;
use Jose\Component\Signature\JWSVerifier;
use Jose\Component\Signature\Serializer\CompactSerializer;
use JsonException;
use Override;
use Phil\IdentityProviderMicrosoftBundle\Application\Contract\SigningKeyIssuers;
use Phil\IdentityProviderMicrosoftBundle\Application\MicrosoftSettings;
use SensitiveParameter;
use SodiumException;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Service\ResetInterface;

/**
 * The cache of the key set given to Symfony's `OidcSignatureVerifier`, which tries every key of the set, whichever the
 * token names, and does not read the `issuer` Microsoft adds to each: this cache remembers the set the verifier just
 * read, and answers for it.
 */
final class MicrosoftSigningKeys implements CacheInterface, SigningKeyIssuers, ResetInterface
{
    /** @var array<array-key, mixed> */
    private array $keys = [];

    public function __construct(
        private readonly CacheInterface $cache,
    ) {
    }

    /**
     * @param array<array-key, mixed>|null $metadata
     */
    #[Override]
    public function get(string $key, callable $callback, ?float $beta = null, ?array &$metadata = null): mixed
    {
        $value = $this->cache->get($key, $callback, $beta, $metadata);
        $this->remember($value);

        return $value;
    }

    #[Override]
    public function delete(string $key): bool
    {
        return $this->cache->delete($key);
    }

    #[Override]
    public function signs(#[SensitiveParameter] string $idToken, string $tenant): bool
    {
        $id = $this->keyId($idToken);

        // The issuer is that of the key that made the signature, not only of the one the header names: a key of one
        // tenant would otherwise sign for every other by naming a key they share.
        return null !== $id && array_any($this->keys, fn (mixed $key): bool => \is_array($key)
            && $id === ($key['kid'] ?? null)
            && \is_string($key['issuer'] ?? null)
            && MicrosoftSettings::issuerOf($tenant) === str_ireplace('{tenantid}', $tenant, $key['issuer'])
            && $this->signed($idToken, $key));
    }

    #[Override]
    public function reset(): void
    {
        $this->keys = [];
    }

    private function remember(mixed $set): void
    {
        $this->keys = \is_array($set) && \is_array($set['keys'] ?? null) ? $set['keys'] : [];
    }

    /**
     * @param array<array-key, mixed> $key
     */
    private function signed(#[SensitiveParameter] string $idToken, array $key): bool
    {
        return new JWSVerifier(new AlgorithmManager([new RS256()]))
            ->verify(new CompactSerializer()->unserialize($idToken), new JWK($key), 0)
            ->isVerified();
    }

    private function keyId(#[SensitiveParameter] string $idToken): ?string
    {
        try {
            $header = json_decode(sodium_base642bin(explode('.', $idToken)[0], \SODIUM_BASE64_VARIANT_URLSAFE_NO_PADDING), true, 16, \JSON_THROW_ON_ERROR);
        } catch (JsonException|SodiumException) {
            return null;
        }

        $id = \is_array($header) ? $header['kid'] ?? null : null;

        return \is_string($id) ? $id : null;
    }
}

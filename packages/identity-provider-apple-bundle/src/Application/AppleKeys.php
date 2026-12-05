<?php

declare(strict_types=1);

namespace Phil\IdentityProviderAppleBundle\Application;

use Phil\IdentityProviderAppleBundle\Application\Exception\KeysUnavailable;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Psr\Log\LoggerInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Apple's signing keys, read from `https://appleid.apple.com/auth/keys` and kept in a PSR-6 pool shared by the
 * servers.
 *
 * The set is fresh for an hour. A key it does not hold reads the set again, at most once a minute, so that a key Apple
 * rotated in is found and a token naming no real key cannot make the servers call Apple on each request. While Apple
 * cannot be read, the last set kept is served if it is less than a day old, with a warning in the log, and read again a
 * minute later; past a day, or with no set kept, no key is served. Only RSA signing keys with a string `kid` are kept:
 * Symfony's own reader of key sets is internal.
 */
final readonly class AppleKeys
{
    public const string CACHE_KEY = 'phil_idp_apple.keys';

    /** The seconds a set is fresh. */
    public const int FRESH = 3600;

    /** The seconds before a key the set does not hold reads it again. */
    public const int ROTATION = 60;

    /** The seconds a set is served while Apple cannot be read. */
    public const int STALE_LIMIT = 86_400;

    /** The seconds before a failed read is tried again. */
    public const int RETRY = 60;

    public function __construct(
        private HttpClientInterface $http,
        private CacheItemPoolInterface $cache,
        private ClockInterface $clock,
        private ?LoggerInterface $logger = null,
        private string $url = AppleSettings::KEYS_URL,
    ) {
    }

    /**
     * The key of this identifier, as its JWK members; null when Apple's set holds none.
     *
     * @return array<string, string>|null
     *
     * @throws KeysUnavailable when the keys cannot be read, and no set younger than a day is kept
     */
    public function find(string $kid): ?array
    {
        $now = $this->clock->now()->getTimestamp();
        $item = $this->cache->getItem(self::CACHE_KEY);
        $state = $this->state($item->isHit() ? $item->get() : null, $now);
        $failure = null;

        if ($this->isDue($state, $kid, $now) && $now >= $state['retry_at']) {
            try {
                $state = ['keys' => $this->fetch(), 'fetched_at' => $now, 'retry_at' => 0];
            } catch (KeysUnavailable $keysUnavailable) {
                $failure = $keysUnavailable;
                $state['retry_at'] = $now + self::RETRY;
            }

            $this->cache->save($item->set($state)->expiresAfter(self::STALE_LIMIT));
        }

        $fetchedAt = $state['fetched_at'];

        if (null === $fetchedAt || $now - $fetchedAt >= self::STALE_LIMIT) {
            throw $failure ?? KeysUnavailable::stale();
        }

        if ($failure instanceof KeysUnavailable) {
            $this->logger?->warning("Apple's signing keys could not be read; the set read {age} seconds ago is served: {cause}", [
                'age' => $now - $fetchedAt,
                'cause' => $failure->getPrevious()?->getMessage() ?? $failure->getMessage(),
            ]);
        }

        return $state['keys'][$kid] ?? null;
    }

    /**
     * @param array{keys: array<string, array<string, string>>, fetched_at: ?int, retry_at: int} $state
     */
    private function isDue(array $state, string $kid, int $now): bool
    {
        if (null === $state['fetched_at']) {
            return true;
        }

        $age = $now - $state['fetched_at'];

        return $age >= self::FRESH || (!isset($state['keys'][$kid]) && $age >= self::ROTATION);
    }

    /**
     * @return array{keys: array<string, array<string, string>>, fetched_at: ?int, retry_at: int}
     */
    private function state(mixed $held, int $now): array
    {
        $state = ['keys' => [], 'fetched_at' => null, 'retry_at' => $now];

        if (!\is_array($held) || !\is_int($held['retry_at'] ?? null)) {
            return $state;
        }

        $state['retry_at'] = $held['retry_at'];

        if (\is_int($held['fetched_at'] ?? null) && \is_array($held['keys'] ?? null)) {
            $state['keys'] = $this->keys($held['keys']);
            $state['fetched_at'] = [] === $state['keys'] ? null : $held['fetched_at'];
        }

        return $state;
    }

    /**
     * @return array<string, array<string, string>>
     *
     * @throws KeysUnavailable
     */
    private function fetch(): array
    {
        try {
            $set = $this->http->request('GET', $this->url)->toArray();
        } catch (ExceptionInterface $exception) {
            throw KeysUnavailable::because($exception);
        }

        $keys = $this->keys(\is_array($set['keys'] ?? null) ? $set['keys'] : []);

        if ([] === $keys) {
            throw KeysUnavailable::unusable();
        }

        return $keys;
    }

    /**
     * The RSA signing keys of a set, by identifier: `kty` `RSA`, `use` `sig`, `alg` `RS256` when given, a string
     * `kid`, and a modulus and an exponent in base64url.
     *
     * @param array<array-key, mixed> $set
     *
     * @return array<string, array<string, string>>
     */
    private function keys(array $set): array
    {
        $keys = [];

        foreach ($set as $key) {
            if (!\is_array($key)
                || 'RSA' !== ($key['kty'] ?? null)
                || 'sig' !== ($key['use'] ?? null)
                || ($key['alg'] ?? 'RS256') !== 'RS256'
                || !\is_string($key['kid'] ?? null) || '' === $key['kid'] || \strlen($key['kid']) > 255
                || !$this->isBase64Url($key['n'] ?? null)
                || !$this->isBase64Url($key['e'] ?? null)) {
                continue;
            }

            $keys[$key['kid']] = ['kty' => 'RSA', 'use' => 'sig', 'alg' => 'RS256', 'kid' => $key['kid'], 'n' => $key['n'], 'e' => $key['e']];
        }

        return $keys;
    }

    /**
     * @phpstan-assert-if-true string $value
     */
    private function isBase64Url(mixed $value): bool
    {
        return \is_string($value) && 1 === preg_match('/^[A-Za-z0-9_-]{1,2048}$/D', $value);
    }
}

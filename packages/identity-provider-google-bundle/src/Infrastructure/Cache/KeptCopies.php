<?php

declare(strict_types=1);

namespace Phil\IdentityProviderGoogleBundle\Infrastructure\Cache;

use Closure;
use DateTimeImmutable;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;

/**
 * The last copy of each value a cache computation reads from Google, kept apart and served while Google cannot be read:
 * what `StaleSigningKeys` and `StaleDiscoveryDocument` share.
 *
 * Each value the computation returns, and asks to be saved, is kept a second time under a key of its own, with the end
 * of the freshness the computation gave it. When the computation fails with an HTTP or network failure, or an
 * `AuthenticationException` — Symfony's reading of an answer that is not what was asked —, that copy is served
 * instead, for at most 24 hours after the end of its freshness and never beyond: past that, or without a copy, the
 * failure is thrown as before. A copy served is put back in the cache for 60 seconds at most, so that Google is tried
 * again once a minute.
 *
 * @internal
 */
final readonly class KeptCopies
{
    /** How long after the end of its freshness a copy may still be served, in seconds. */
    public const int GRACE = 86_400;

    /** The longest a copy served is cached before Google is tried again, in seconds. */
    public const int RETRY = 60;

    public function __construct(
        private CacheInterface&CacheItemPoolInterface $pool,
        private string $prefix,
        private ClockInterface $clock,
    ) {
    }

    /**
     * Reads the value of `$key` from the pool, computed by `$callback` when the pool does not hold it, and serves the
     * last copy kept when the computation fails: `$served` is given the copy, the end of its freshness, the last moment
     * it may be served, the failure and the time now, and returns what is served.
     *
     * @param callable(ItemInterface, bool): mixed                                                                                  $callback
     * @param Closure(mixed, DateTimeImmutable, DateTimeImmutable, AuthenticationException|HttpException, DateTimeImmutable): mixed $served
     * @param array<array-key, mixed>|null                                                                                          $metadata
     */
    public function get(string $key, callable $callback, ?float $beta, ?array &$metadata, Closure $served): mixed
    {
        return $this->pool->get($key, function (ItemInterface $item, bool &$save) use ($key, $callback, $served): mixed {
            $now = $this->clock->now();
            $observed = new ObservedLifetime($item, $now);

            try {
                $value = $callback($observed, $save);
            } catch (AuthenticationException|HttpException $failure) {
                return $this->stale($key, $item, $save, $now, $failure, $served);
            }

            // A value the computation does not want cached is not kept either, lest it be served later.
            if ($save) {
                $this->keep($key, $value, $observed->expiry ?? $now->getTimestamp());
            }

            return $value;
        }, $beta, $metadata);
    }

    private function keep(string $key, mixed $value, int $freshUntil): void
    {
        $copy = $this->pool->getItem($this->copyKey($key));

        $this->pool->save($copy->set(['value' => $value, 'fresh_until' => $freshUntil])->expiresAt(new DateTimeImmutable('@'.($freshUntil + self::GRACE))));
    }

    /**
     * @param Closure(mixed, DateTimeImmutable, DateTimeImmutable, AuthenticationException|HttpException, DateTimeImmutable): mixed $served
     *
     * @param-out true $save
     */
    private function stale(string $key, ItemInterface $item, bool &$save, DateTimeImmutable $now, AuthenticationException|HttpException $failure, Closure $served): mixed
    {
        $copy = $this->pool->getItem($this->copyKey($key));
        $kept = $copy->get();

        // A copy missing from the pool reads as null.
        if (!\is_array($kept) || !\is_int($kept['fresh_until'] ?? null)) {
            throw $failure;
        }

        $staleSince = new DateTimeImmutable('@'.$kept['fresh_until']);
        $servedUntil = new DateTimeImmutable('@'.($kept['fresh_until'] + self::GRACE));
        $left = $servedUntil->getTimestamp() - $now->getTimestamp();

        if ($left < 1) {
            throw $failure;
        }

        // Cached even when the computation asked otherwise before it failed, so that Google is tried once a minute.
        $save = true;
        $item->expiresAfter(min(self::RETRY, $left));

        return $served($kept['value'] ?? null, $staleSince, $servedUntil, $failure, $now);
    }

    private function copyKey(string $key): string
    {
        return $this->prefix.hash('xxh128', $key);
    }
}

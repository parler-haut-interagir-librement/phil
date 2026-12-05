<?php

declare(strict_types=1);

namespace Phil\IdentityProviderGoogleBundle\Infrastructure\Cache;

use DateTimeImmutable;
use Override;
use Phil\IdentityProviderGoogleBundle\Application\Event\SigningKeysServedStale;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;

/**
 * The cache of Google's signing keys given to Symfony's `OidcSignatureVerifier`, which keeps a last copy of each set
 * of keys and serves it while Google cannot be read: a Google outage, or a network cut, does not stop every sign-in
 * and every security event the moment the keys' freshness ends.
 *
 * Each set the verifier reads from Google is kept a second time, apart, with the end of the freshness Google gave it by
 * `Cache-Control` or `Expires`. When the keys must be read again and Google cannot be — an HTTP or network failure, an
 * answer that is not a set of keys —, that copy is served instead, for at most 24 hours after the end of its freshness
 * and never beyond: past that, the failure is thrown as before. A copy served is put back in the cache for 60 seconds
 * at most, so that Google is tried again once a minute, and its time of reading is set to now, so that the verifier's
 * refetch for an unknown `kid` waits that minute too instead of calling Google for each token. Each time, a warning is
 * logged and `SigningKeysServedStale` dispatched.
 *
 * A copy only serves keys Google signed with before: a key Google rotated in during the outage stays unknown, and the
 * tokens it signed are refused until Google answers again.
 */
final readonly class StaleSigningKeys implements CacheInterface
{
    /** How long after the end of its freshness a copy may still be served, in seconds. */
    public const int GRACE = KeptCopies::GRACE;

    /** The longest a copy served is cached before Google is tried again, in seconds. */
    public const int RETRY = KeptCopies::RETRY;

    private const string KEY_PREFIX = 'phil_idp_google.stale_keys.';

    private KeptCopies $copies;

    public function __construct(
        private CacheInterface&CacheItemPoolInterface $pool,
        private string $keys,
        ClockInterface $clock,
        private ?LoggerInterface $logger = null,
        private ?EventDispatcherInterface $dispatcher = null,
    ) {
        $this->copies = new KeptCopies($pool, self::KEY_PREFIX, $clock);
    }

    /**
     * @param array<array-key, mixed>|null $metadata
     */
    #[Override]
    public function get(string $key, callable $callback, ?float $beta = null, ?array &$metadata = null): mixed
    {
        return $this->copies->get($key, $callback, $beta, $metadata, $this->served(...));
    }

    #[Override]
    public function delete(string $key): bool
    {
        return $this->pool->delete($key);
    }

    private function served(mixed $value, DateTimeImmutable $staleSince, DateTimeImmutable $servedUntil, AuthenticationException|HttpException $failure, DateTimeImmutable $now): mixed
    {
        $this->logger?->warning("Google's {keys} signing keys, stale since {stale_since}, could not be read again; the copy kept is served until {served_until}: {failure}", [
            'keys' => $this->keys,
            'stale_since' => $staleSince->format(\DATE_ATOM),
            'served_until' => $servedUntil->format(\DATE_ATOM),
            'failure' => $failure->getMessage(),
        ]);
        $this->dispatcher?->dispatch(new SigningKeysServedStale($this->keys, $staleSince, $servedUntil));

        if (\is_array($value) && \array_key_exists('fetched_at', $value)) {
            $value['fetched_at'] = $now->getTimestamp();
        }

        return $value;
    }
}

<?php

declare(strict_types=1);

namespace Phil\IdentityProviderGoogleBundle\Infrastructure\Cache;

use DateTimeImmutable;
use Override;
use Phil\IdentityProviderGoogleBundle\Application\Event\DiscoveryDocumentServedStale;
use Psr\Cache\CacheItemPoolInterface;
use Psr\Clock\ClockInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Security\Core\Exception\AuthenticationException;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface as HttpException;

/**
 * The cache of Google's discovery documents given to Symfony's `OidcDiscovery`, which keeps a last copy of each
 * document and serves it while Google cannot be read, as `StaleSigningKeys` does for the keys: without it, the keys'
 * copy would be of no use once the document that names their address could not be read again.
 *
 * Each document `OidcDiscovery` reads from Google, checked and saved — its issuer, its endpoints over HTTPS —, is kept
 * a second time, apart, with the end of the 24 hours of freshness it is cached for. When it must be read again and
 * Google cannot be — an HTTP or network failure, a document `OidcDiscovery` refuses —, that copy is served instead, for
 * at most 24 hours after the end of its freshness and never beyond: past that, the failure is thrown as before. A copy
 * served is put back in the cache for 60 seconds at most, so that Google is tried again once a minute, and
 * `OidcDiscovery` checks its issuer again as it reads it. Each time, a warning is logged and
 * `DiscoveryDocumentServedStale` dispatched. A document `OidcDiscovery` does not save, its address unknown, is not
 * kept either.
 */
final readonly class StaleDiscoveryDocument implements CacheInterface
{
    private const string KEY_PREFIX = 'phil_idp_google.stale_discovery.';

    private KeptCopies $copies;

    public function __construct(
        private CacheInterface&CacheItemPoolInterface $pool,
        private string $document,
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

    private function served(mixed $value, DateTimeImmutable $staleSince, DateTimeImmutable $servedUntil, AuthenticationException|HttpException $failure): mixed
    {
        $this->logger?->warning("Google's {document} discovery document, stale since {stale_since}, could not be read again; the copy kept is served until {served_until}: {failure}", [
            'document' => $this->document,
            'stale_since' => $staleSince->format(\DATE_ATOM),
            'served_until' => $servedUntil->format(\DATE_ATOM),
            'failure' => $failure->getMessage(),
        ]);
        $this->dispatcher?->dispatch(new DiscoveryDocumentServedStale($this->document, $staleSince, $servedUntil));

        return $value;
    }
}

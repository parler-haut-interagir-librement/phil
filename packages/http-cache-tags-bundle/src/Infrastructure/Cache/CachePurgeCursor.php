<?php

declare(strict_types=1);

namespace Phil\HttpCacheTagsBundle\Infrastructure\Cache;

use DateTimeImmutable;
use Override;
use Phil\HttpCacheTagsBundle\Application\Contract\PurgeCursor;
use Psr\Cache\CacheItemPoolInterface;

/**
 * The cursor in a cache pool, for as long as the pool keeps it. Clearing the pool forgets it: the next run looks back its
 * window only.
 */
final readonly class CachePurgeCursor implements PurgeCursor
{
    private const string KEY = 'phil_http_cache_tags.purge_cursor';

    public function __construct(
        private CacheItemPoolInterface $pool,
    ) {
    }

    #[Override]
    public function last(): ?DateTimeImmutable
    {
        $timestamp = $this->pool->getItem(self::KEY)->get();

        return \is_int($timestamp) ? new DateTimeImmutable('@'.$timestamp) : null;
    }

    #[Override]
    public function advance(DateTimeImmutable $until): void
    {
        $this->pool->save($this->pool->getItem(self::KEY)->set($until->getTimestamp()));
    }
}

<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Infrastructure\Cache;

use Override;
use Phil\IpAnonymizer\Contract\ExpiringSaltStore;
use SensitiveParameter;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;

/**
 * The salt of the day in a cache pool, forgotten when the entry expires. Every server reaches the same pool, which is
 * neither saved nor backed up: a salt that outlives its day links the listeners of two days again.
 *
 * One entry holds the salt of every day in turn: a pool of files keeps an expired entry on the disk until it is written
 * again, which an entry per day would never be. Two servers that begin a day at the same instant may each draw a salt;
 * the last one stays, and the listeners counted under the other may count again.
 */
final readonly class CachedSalts implements ExpiringSaltStore
{
    private const string KEY = 'phil_podcast.salt';

    public function __construct(
        private CacheInterface $cache,
    ) {
    }

    #[Override]
    public function claim(string $saltId, #[SensitiveParameter] string $candidate, int $ttlSeconds): string
    {
        $draw = static function (ItemInterface $item) use ($saltId, $candidate, $ttlSeconds): array {
            $item->expiresAfter($ttlSeconds);

            return ['id' => $saltId, 'salt' => $candidate];
        };

        // Beta 0: a salt renewed before its expiry would count the listeners of the day twice.
        $kept = $this->cache->get(self::KEY, $draw, 0.0);

        if ($saltId !== $kept['id']) {
            $this->cache->delete(self::KEY);
            $kept = $this->cache->get(self::KEY, $draw, 0.0);
        }

        return $kept['salt'];
    }
}

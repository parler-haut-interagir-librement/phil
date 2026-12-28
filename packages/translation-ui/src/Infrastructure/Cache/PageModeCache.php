<?php

declare(strict_types=1);

namespace Phil\TranslationUi\Infrastructure\Cache;

use Override;
use Phil\TranslationUi\Application\Contract\PageMode;
use Symfony\Component\Cache\Adapter\NullAdapter;
use Symfony\Contracts\Cache\TagAwareCacheInterface;

/**
 * A cache of the fragments of the public pages, that a translator who turned the page mode on neither reads nor fills:
 * the marks of their page are numbered for that page alone.
 */
final readonly class PageModeCache implements TagAwareCacheInterface
{
    public function __construct(
        private TagAwareCacheInterface $cache,
        private PageMode $mode,
    ) {
    }

    /**
     * @param array<array-key, mixed>|null $metadata
     */
    #[Override]
    public function get(string $key, callable $callback, ?float $beta = null, ?array &$metadata = null): mixed
    {
        return $this->mode->isOn() ? new NullAdapter()->get($key, $callback) : $this->cache->get($key, $callback, $beta, $metadata);
    }

    #[Override]
    public function delete(string $key): bool
    {
        return $this->cache->delete($key);
    }

    /**
     * @param string[] $tags
     */
    #[Override]
    public function invalidateTags(array $tags): bool
    {
        return $this->cache->invalidateTags($tags);
    }
}

<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Contract;

use Closure;
use Phil\PodcastBundle\Domain\Exception\NotFound;
use Phil\PodcastBundle\Domain\Model\Podcast;

/**
 * Where the podcasts are kept.
 */
interface PodcastRepository
{
    public function add(Podcast $podcast): void;

    public function get(string $id): ?Podcast;

    public function bySlug(string $slug): ?Podcast;

    /**
     * @return list<Podcast> by slug
     */
    public function all(int $limit, int $offset): array;

    /**
     * Changes a podcast under its lock.
     *
     * @param Closure(Podcast): void $change
     *
     * @throws NotFound
     */
    public function change(string $id, Closure $change): Podcast;

    /**
     * Removes the podcast and its private feeds. Its episodes are removed before.
     */
    public function remove(string $id): bool;
}

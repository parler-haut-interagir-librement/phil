<?php

declare(strict_types=1);

namespace Phil\PodcastBundle\Domain\Contract;

use Phil\PodcastBundle\Domain\Exception\NotFound;
use Phil\PodcastBundle\Domain\Model\PrivateFeed;

/**
 * Where the private feeds are kept.
 */
interface PrivateFeedRepository
{
    /**
     * Keeps a feed in place of the one the subscriber has for the same podcast.
     *
     * @throws NotFound when the podcast was removed
     */
    public function replace(PrivateFeed $feed): void;

    /**
     * The feed of one of these hashes: a token hashed under each key.
     *
     * @param list<string> $hashes
     */
    public function byToken(array $hashes): ?PrivateFeed;

    /**
     * @return list<PrivateFeed> the oldest first
     */
    public function ofSubscriber(string $subscriber): array;

    public function remove(string $id): bool;
}

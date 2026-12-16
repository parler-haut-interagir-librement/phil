<?php

declare(strict_types=1);

namespace Phil\ShareLinks\Contract;

use Phil\ShareLinks\SharedResource;
use Phil\ShareLinks\ShareLink;

/**
 * Where the links are kept, revoked and expired ones included, so the owner sees what was shared and when it stopped.
 */
interface ShareLinkStore
{
    public function get(string $id): ?ShareLink;

    /**
     * The link whose token has this keyed hash; a database looks it up by an index on the hash.
     */
    public function findByTokenHash(string $tokenHash): ?ShareLink;

    /**
     * Saves a new link, or replaces the one with the same id.
     */
    public function save(ShareLink $link): void;

    /**
     * @return list<ShareLink> every link made for the resource itself, in any state, oldest first
     */
    public function forResource(SharedResource $resource): array;
}

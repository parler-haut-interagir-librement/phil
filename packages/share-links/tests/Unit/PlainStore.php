<?php

declare(strict_types=1);

namespace Phil\ShareLinks\Tests\Unit;

use Override;
use Phil\ShareLinks\Contract\ShareLinkStore;
use Phil\ShareLinks\SharedResource;
use Phil\ShareLinks\ShareLink;

/**
 * A store written before the optional contracts: it only saves whole links.
 */
final readonly class PlainStore implements ShareLinkStore
{
    public function __construct(private ShareLinkStore $store)
    {
    }

    #[Override]
    public function get(string $id): ?ShareLink
    {
        return $this->store->get($id);
    }

    #[Override]
    public function findByTokenHash(string $tokenHash): ?ShareLink
    {
        return $this->store->findByTokenHash($tokenHash);
    }

    #[Override]
    public function save(ShareLink $link): void
    {
        $this->store->save($link);
    }

    #[Override]
    public function forResource(SharedResource $resource): array
    {
        return $this->store->forResource($resource);
    }
}

<?php

declare(strict_types=1);

namespace Phil\ShareLinks;

use Override;
use Phil\ShareLinks\Contract\ShareLinkStore;

/**
 * A store for tests and for a script that runs once and exits.
 */
final class InMemoryShareLinkStore implements ShareLinkStore
{
    /** @var array<string, ShareLink> by id, in the order they were first saved */
    private array $links = [];

    #[Override]
    public function get(string $id): ?ShareLink
    {
        return $this->links[$id] ?? null;
    }

    #[Override]
    public function findByTokenHash(string $tokenHash): ?ShareLink
    {
        foreach ($this->links as $link) {
            if ($link->tokenHash === $tokenHash) {
                return $link;
            }
        }

        return null;
    }

    #[Override]
    public function save(ShareLink $link): void
    {
        $this->links[$link->id] = $link;
    }

    #[Override]
    public function forResource(SharedResource $resource): array
    {
        return array_values(array_filter($this->links, static fn (ShareLink $link): bool => $link->resource->equals($resource)));
    }
}

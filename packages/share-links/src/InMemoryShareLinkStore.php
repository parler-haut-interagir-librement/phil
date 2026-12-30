<?php

declare(strict_types=1);

namespace Phil\ShareLinks;

use DateTimeImmutable;
use Override;
use Phil\ShareLinks\Contract\MarksShareLinks;
use Phil\ShareLinks\Contract\RenewsPasswordHash;
use Phil\ShareLinks\Contract\ShareLinkStore;
use SensitiveParameter;

/**
 * A store for tests and for a script that runs once and exits.
 */
final class InMemoryShareLinkStore implements ShareLinkStore, MarksShareLinks, RenewsPasswordHash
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
    public function renewPasswordHash(string $id, #[SensitiveParameter] string $current, #[SensitiveParameter] string $renewed): bool
    {
        $link = $this->get($id);
        if (!$link instanceof ShareLink || $link->passwordHash !== $current) {
            return false;
        }

        $this->save($link->withPasswordHash($renewed));

        return true;
    }

    #[Override]
    public function markAlerted(string $id, DateTimeImmutable $at): bool
    {
        $link = $this->get($id);
        if (!$link instanceof ShareLink || $link->alertedAt instanceof DateTimeImmutable || $link->revokedAt instanceof DateTimeImmutable) {
            return false;
        }

        $this->save($link->alerted($at));

        return true;
    }

    #[Override]
    public function markRevoked(string $id, string $by, DateTimeImmutable $at): bool
    {
        $link = $this->get($id);
        if (!$link instanceof ShareLink || $link->revokedAt instanceof DateTimeImmutable) {
            return false;
        }

        $this->save($link->revoked($by, $at));

        return true;
    }

    #[Override]
    public function forResource(SharedResource $resource): array
    {
        return array_values(array_filter($this->links, static fn (ShareLink $link): bool => $link->resource->equals($resource)));
    }
}

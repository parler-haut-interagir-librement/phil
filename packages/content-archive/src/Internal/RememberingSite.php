<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Internal;

use Override;
use Phil\ContentArchive\Matches;
use Phil\ContentTransfer\Contract\IdentityMapInterface;
use Phil\ContentTransfer\Contract\TargetSiteInterface;
use Phil\ContentTransfer\Incoming;
use Phil\ContentTransfer\Item;

/**
 * The target site, whose accepted updates make a match remembered: the importer of phil/content-transfer remembers what
 * it creates and links, not the record a person matched with a root, which it updates.
 *
 * @internal
 */
final readonly class RememberingSite implements TargetSiteInterface
{
    public function __construct(
        private TargetSiteInterface $target,
        private IdentityMapInterface $identities,
        private Matches $matches,
        private string $origin,
    ) {
    }

    #[Override]
    public function exists(string $kind, string $targetId): bool
    {
        return $this->target->exists($kind, $targetId);
    }

    #[Override]
    public function find(Item $item): ?string
    {
        return $this->target->find($item);
    }

    #[Override]
    public function create(Incoming $incoming): string
    {
        return $this->target->create($incoming);
    }

    #[Override]
    public function update(string $targetId, Incoming $incoming): void
    {
        $this->target->update($targetId, $incoming);

        if ($this->matches->targetOf($incoming->item->ref) === $targetId) {
            $this->identities->remember($this->origin, $incoming->item->ref, $targetId);
        }
    }

    #[Override]
    public function addressOf(string $kind, string $targetId): ?string
    {
        return $this->target->addressOf($kind, $targetId);
    }
}

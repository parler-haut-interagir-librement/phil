<?php

declare(strict_types=1);

namespace Phil\ContentArchive\Revision;

use Phil\ContentArchive\Exception\InvalidConfiguration;
use Phil\ContentTransfer\ItemRef;

/**
 * The versions of a content, the oldest first, and the one that is current.
 */
final readonly class RevisionHistory
{
    public Revision $current;

    /**
     * @param list<Revision> $revisions the oldest first
     */
    public function __construct(
        public ItemRef $ref,
        public array $revisions,
        string $currentId,
    ) {
        $ids = array_map(static fn (Revision $revision): string => $revision->id, $revisions);

        if (\count($ids) !== \count(array_flip($ids))) {
            throw InvalidConfiguration::because('Two revisions of a history have the same identifier.');
        }

        $this->current = $this->revision($currentId) ?? throw InvalidConfiguration::because('The current revision is one of the history.');
    }

    public function revision(string $id): ?Revision
    {
        return array_find($this->revisions, static fn (Revision $revision): bool => $revision->id === $id);
    }

    /**
     * The revisions saved after one, the oldest first.
     *
     * @return list<Revision>
     */
    public function after(Revision $revision): array
    {
        $position = array_search($revision->id, array_map(static fn (Revision $one): string => $one->id, $this->revisions), true);

        return false === $position ? [] : \array_slice($this->revisions, $position + 1);
    }
}

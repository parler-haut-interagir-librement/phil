<?php

declare(strict_types=1);

namespace Phil\Spaces;

/**
 * A space: a group, an organization, a course — any place of the application that enables modules — named by its kind
 * and the identifier the application gives it.
 */
final readonly class SpaceRef
{
    public string $kind;

    public string $id;

    public function __construct(string $kind, string $id)
    {
        $this->kind = Identifier::name($kind, 'kind of space');
        $this->id = Identifier::spaceId($id);
    }

    public function equals(self $other): bool
    {
        return $this->kind === $other->kind && $this->id === $other->id;
    }

    /**
     * One string for the space, for a cache key or a lock name: the kind, a colon and the identifier.
     */
    public function key(): string
    {
        return $this->kind.':'.$this->id;
    }
}

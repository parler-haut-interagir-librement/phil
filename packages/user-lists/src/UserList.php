<?php

declare(strict_types=1);

namespace Phil\UserLists;

use DateTimeImmutable;

/**
 * A list of members one member keeps: its identifier, its owner, what the owner asked of it, and when it was made and
 * last changed. The members are read apart, from the store.
 */
final readonly class UserList
{
    public function __construct(
        public string $id,
        public string $owner,
        public ListDefinition $definition,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
    ) {
    }

    public function isShared(): bool
    {
        return Visibility::Shared === $this->definition->visibility;
    }

    /**
     * Whether the viewer, a member or nobody signed in, may see the list and its members.
     */
    public function isVisibleTo(?string $viewer): bool
    {
        return $this->isShared() || $viewer === $this->owner;
    }

    public function withDefinition(ListDefinition $definition, DateTimeImmutable $at): self
    {
        return new self($this->id, $this->owner, $definition, $this->createdAt, $at);
    }

    /**
     * The list as an export of the owner's data gives it, members aside.
     *
     * @return array{id: string, created_at: string, updated_at: string, title: string, description: string, visibility: string, exclusive: bool, replies_policy: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'created_at' => $this->createdAt->format(\DATE_ATOM),
            'updated_at' => $this->updatedAt->format(\DATE_ATOM),
        ] + $this->definition->toArray();
    }
}

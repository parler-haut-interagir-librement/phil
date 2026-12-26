<?php

declare(strict_types=1);

namespace Phil\CuratedLists;

use DateTimeImmutable;

/**
 * A list a member curates: its identifier, its owner, what the owner asked of it, the collaborators who curate it with
 * them, and when it was made and last changed. The entries are read apart, from the store.
 */
final readonly class CuratedList
{
    /**
     * @param list<string> $collaborators in the order they accepted, the owner never among them
     * @param list<string> $invited       the members invited who have not answered, in the order they were invited: they do
     *                                    not curate the list, nor see it when it is private
     */
    public function __construct(
        public string $id,
        public string $owner,
        public ListDefinition $definition,
        public array $collaborators,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public array $invited = [],
    ) {
    }

    /**
     * Whether the member curates the list: its owner or one of its collaborators. Nobody signed in is a null member.
     */
    public function isCurator(?string $member): bool
    {
        return $member === $this->owner || \in_array($member, $this->collaborators, true);
    }

    /**
     * Whether anyone, signed in or not, may see the list and its entries.
     */
    public function isPublic(): bool
    {
        return Access::Private !== $this->definition->access;
    }

    /**
     * Whether the viewer, a member or nobody signed in, may see the list and its entries.
     */
    public function isVisibleTo(?string $viewer): bool
    {
        return $this->isPublic() || $this->isCurator($viewer);
    }

    public function withDefinition(ListDefinition $definition, DateTimeImmutable $at): self
    {
        return new self($this->id, $this->owner, $definition, $this->collaborators, $this->createdAt, $at, $this->invited);
    }

    /**
     * @param list<string> $collaborators
     */
    public function withCollaborators(array $collaborators, DateTimeImmutable $at): self
    {
        return new self($this->id, $this->owner, $this->definition, $collaborators, $this->createdAt, $at, $this->invited);
    }

    /**
     * @param list<string> $invited
     */
    public function withInvited(array $invited): self
    {
        return new self($this->id, $this->owner, $this->definition, $this->collaborators, $this->createdAt, $this->updatedAt, $invited);
    }

    /**
     * The list as an export of its owner's data gives it, entries aside.
     *
     * @return array{id: string, created_at: string, updated_at: string, collaborators: list<string>, invited: list<string>, title: string, description: string, access: string, ranked: bool}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'created_at' => $this->createdAt->format(\DATE_ATOM),
            'updated_at' => $this->updatedAt->format(\DATE_ATOM),
            'collaborators' => $this->collaborators,
            'invited' => $this->invited,
        ] + $this->definition->toArray();
    }
}

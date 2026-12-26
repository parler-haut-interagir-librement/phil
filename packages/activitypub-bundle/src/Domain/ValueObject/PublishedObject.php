<?php

declare(strict_types=1);

namespace Phil\ActivitypubBundle\Domain\ValueObject;

use DateTimeImmutable;

/**
 * An object an actor of the site published through the Publisher: what its address serves, and what the outbox of the
 * actor lists. Deleted, only its address is kept, which then answers as a Tombstone.
 */
final readonly class PublishedObject
{
    /**
     * @param array<array-key, mixed> $document the object as sent, empty once deleted
     */
    public function __construct(
        public Address $id,
        public Address $actor,
        public array $document,
        public bool $public,
        public DateTimeImmutable $publishedAt,
        public ?DateTimeImmutable $deletedAt = null,
    ) {
    }

    public function isDeleted(): bool
    {
        return $this->deletedAt instanceof DateTimeImmutable;
    }

    public function delete(DateTimeImmutable $now): self
    {
        return new self($this->id, $this->actor, [], $this->public, $this->publishedAt, $now);
    }
}

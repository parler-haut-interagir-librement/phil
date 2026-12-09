<?php

declare(strict_types=1);

namespace Phil\AdminNotes;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * A note kept on a record: its identifier, a ULID whose time is the moment it was written, the record, who reads it,
 * its author, its body, whether it is pinned on top of the record, and when it was written, last changed and pinned.
 *
 * The author is null once the member who wrote a staff note was forgotten: the note stays with the organisation's
 * record, without a name.
 */
final readonly class Note
{
    public function __construct(
        public string $id,
        public RecordRef $record,
        public Scope $scope,
        public ?string $author,
        public string $body,
        public DateTimeImmutable $createdAt,
        public DateTimeImmutable $updatedAt,
        public ?DateTimeImmutable $pinnedAt = null,
    ) {
    }

    public function isPinned(): bool
    {
        return $this->pinnedAt instanceof DateTimeImmutable;
    }

    public function isEdited(): bool
    {
        return $this->updatedAt > $this->createdAt;
    }

    public function withBody(string $body, DateTimeImmutable $at): self
    {
        return new self($this->id, $this->record, $this->scope, $this->author, $body, $this->createdAt, $at, $this->pinnedAt);
    }

    public function withPinnedAt(?DateTimeImmutable $at): self
    {
        return new self($this->id, $this->record, $this->scope, $this->author, $this->body, $this->createdAt, $this->updatedAt, $at);
    }

    public function withoutAuthor(): self
    {
        return new self($this->id, $this->record, $this->scope, null, $this->body, $this->createdAt, $this->updatedAt, $this->pinnedAt);
    }

    /**
     * The note as plain data, moments in RFC 3339: for an export or an API.
     *
     * @return array{id: string, record_type: string, record_id: string, scope: string, author: ?string, body: string, created_at: string, updated_at: string, pinned_at: ?string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'record_type' => $this->record->type,
            'record_id' => $this->record->id,
            'scope' => $this->scope->value,
            'author' => $this->author,
            'body' => $this->body,
            'created_at' => $this->createdAt->format(DateTimeInterface::RFC3339),
            'updated_at' => $this->updatedAt->format(DateTimeInterface::RFC3339),
            'pinned_at' => $this->pinnedAt?->format(DateTimeInterface::RFC3339),
        ];
    }
}

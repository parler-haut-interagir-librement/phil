<?php

declare(strict_types=1);

namespace Phil\AdminNotes;

use DateTimeImmutable;
use Phil\AdminNotes\Contract\AdminNotesStoreInterface;

/**
 * The notes in memory, for tests and scripts: they last as long as the object.
 */
final class InMemoryAdminNotesStore implements AdminNotesStoreInterface
{
    /** @var array<string, Note> by identifier */
    private array $notes = [];

    public function find(string $note): ?Note
    {
        return $this->notes[$note] ?? null;
    }

    public function save(Note $note): void
    {
        $this->notes[$note->id] = $note;
    }

    public function delete(string $note): void
    {
        unset($this->notes[$note]);
    }

    public function notesOn(RecordRef $record, Scope $scope, ?string $author): array
    {
        return array_values(array_filter(
            $this->notes,
            static fn (Note $note): bool => $note->record->equals($record) && $note->scope === $scope && (Scope::Staff === $scope || $note->author === $author),
        ));
    }

    public function countOn(RecordRef $record, Scope $scope, ?string $author): array
    {
        $notes = $this->notesOn($record, $scope, $author);

        return [
            'notes' => \count($notes),
            'pinned' => \count(array_filter($notes, static fn (Note $note): bool => $note->isPinned())),
        ];
    }

    public function notesBy(string $author): array
    {
        return array_values(array_filter($this->notes, static fn (Note $note): bool => $note->author === $author));
    }

    public function deleteChangedBefore(DateTimeImmutable $before, bool $keepPinned): int
    {
        return $this->deleteWhere(static fn (Note $note): bool => $note->updatedAt < $before && (!$keepPinned || !$note->isPinned()));
    }

    public function deleteOn(RecordRef $record): int
    {
        return $this->deleteWhere(static fn (Note $note): bool => $note->record->equals($record));
    }

    public function forgetAuthor(string $author): int
    {
        $deleted = $this->deleteWhere(static fn (Note $note): bool => Scope::Personal === $note->scope && $note->author === $author);

        foreach ($this->notesBy($author) as $note) {
            $this->notes[$note->id] = $note->withoutAuthor();
        }

        return $deleted;
    }

    /**
     * @param callable(Note): bool $matches
     */
    private function deleteWhere(callable $matches): int
    {
        $before = \count($this->notes);
        $this->notes = array_filter($this->notes, static fn (Note $note): bool => !$matches($note));

        return $before - \count($this->notes);
    }
}

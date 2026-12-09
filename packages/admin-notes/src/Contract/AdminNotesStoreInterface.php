<?php

declare(strict_types=1);

namespace Phil\AdminNotes\Contract;

use DateTimeImmutable;
use Phil\AdminNotes\Note;
use Phil\AdminNotes\RecordRef;
use Phil\AdminNotes\Scope;

/**
 * Where the notes are kept. The library checks every identifier, bound and right before it calls the store: the store
 * keeps what it is given. No order is asked of it: the library sorts what it reads.
 */
interface AdminNotesStoreInterface
{
    public function find(string $note): ?Note;

    /**
     * Records a note; one with the same identifier is replaced.
     */
    public function save(Note $note): void;

    public function delete(string $note): void;

    /**
     * The notes of the record in the scope: every staff note when the author is null, or the personal notes of that
     * author.
     *
     * @return list<Note>
     */
    public function notesOn(RecordRef $record, Scope $scope, ?string $author): array;

    /**
     * How many notes `notesOn()` would give, and how many of them are pinned.
     *
     * @return array{notes: int, pinned: int}
     */
    public function countOn(RecordRef $record, Scope $scope, ?string $author): array;

    /**
     * Every note the member wrote, of either scope.
     *
     * @return list<Note>
     */
    public function notesBy(string $author): array;

    /**
     * Deletes the notes last changed before the moment, pinned ones too unless asked to keep them, and gives back how
     * many.
     */
    public function deleteChangedBefore(DateTimeImmutable $before, bool $keepPinned): int;

    /**
     * Deletes every note of the record, of either scope, and gives back how many.
     */
    public function deleteOn(RecordRef $record): int;

    /**
     * Deletes the member's personal notes and takes their name off the staff notes they wrote; gives back how many
     * notes were deleted.
     */
    public function forgetAuthor(string $author): int;
}

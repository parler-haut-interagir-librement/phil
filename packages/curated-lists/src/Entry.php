<?php

declare(strict_types=1);

namespace Phil\CuratedLists;

use DateTimeImmutable;

/**
 * An item on a list: its identifier, the list, the item it points to, the note its curator wrote beside it and who wrote
 * that note, who added the item and when. Its place is its order among the list's entries, which the store keeps.
 *
 * The note is up to 1 000 characters, line breaks allowed, trimmed, without a control character.
 */
final readonly class Entry
{
    public const int MAX_NOTE_LENGTH = 1000;

    public string $note;

    /** The member who wrote the note as it stands: `null` without a note, or for one of an author not known. */
    public ?string $noteBy;

    /**
     * @param ?string $noteBy who wrote the note; for `null`, who added the entry if it never changed since
     */
    public function __construct(
        public string $id,
        public string $list,
        public ItemRef $item,
        string $note,
        public string $addedBy,
        public DateTimeImmutable $addedAt,
        public DateTimeImmutable $updatedAt,
        ?string $noteBy = null,
    ) {
        $this->note = self::note($note);
        $this->noteBy = '' === $this->note ? null : $noteBy ?? (0 === ($updatedAt <=> $addedAt) ? $addedBy : null);
    }

    /**
     * Checks a note as a member wrote it, and gives it back trimmed.
     *
     * @throws Exception\InvalidCuratedList
     */
    public static function note(string $note): string
    {
        return Text::check($note, self::MAX_NOTE_LENGTH, true, 'note of an entry');
    }

    /**
     * The entry with another note; a note given back unchanged stays that of its author.
     *
     * @throws Exception\InvalidCuratedList
     */
    public function withNote(string $note, DateTimeImmutable $at, string $by): self
    {
        return new self($this->id, $this->list, $this->item, $note, $this->addedBy, $this->addedAt, $at, self::note($note) === $this->note ? $this->noteBy : $by);
    }

    /**
     * The entry as an export gives it.
     *
     * @return array{id: string, type: string, item: string, note: string, added_by: string, added_at: string, updated_at: string}
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'type' => $this->item->type,
            'item' => $this->item->id,
            'note' => $this->note,
            'added_by' => $this->addedBy,
            'added_at' => $this->addedAt->format(\DATE_ATOM),
            'updated_at' => $this->updatedAt->format(\DATE_ATOM),
        ];
    }
}

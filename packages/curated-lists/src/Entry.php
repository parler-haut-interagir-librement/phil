<?php

declare(strict_types=1);

namespace Phil\CuratedLists;

use DateTimeImmutable;

/**
 * An item on a list: its identifier, the list, the item it points to, the note its curator wrote beside it, who added
 * it and when. Its place is its order among the list's entries, which the store keeps.
 *
 * The note is up to 1 000 characters, line breaks allowed, trimmed, without a control character.
 */
final readonly class Entry
{
    public const int MAX_NOTE_LENGTH = 1000;

    public string $note;

    public function __construct(
        public string $id,
        public string $list,
        public ItemRef $item,
        string $note,
        public string $addedBy,
        public DateTimeImmutable $addedAt,
        public DateTimeImmutable $updatedAt,
    ) {
        $this->note = self::note($note);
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

    public function withNote(string $note, DateTimeImmutable $at): self
    {
        return new self($this->id, $this->list, $this->item, $note, $this->addedBy, $this->addedAt, $at);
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

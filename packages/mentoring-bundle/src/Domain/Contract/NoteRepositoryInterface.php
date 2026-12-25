<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Contract;

use Phil\MentoringBundle\Domain\Model\Mentorship;
use Phil\MentoringBundle\Domain\Model\Note;

/**
 * Where the notes are kept.
 */
interface NoteRepositoryInterface
{
    public function save(Note $note): void;

    /**
     * The notes of a mentorship a participant reads — theirs, and the other person's shared ones —, at most `$limit`.
     *
     * @return list<Note> the most recent first
     */
    public function readBy(Mentorship $mentorship, string $participant, int $limit): array;

    /**
     * The notes a participant wrote, shared or private, by identifier, from the one after `$after`.
     *
     * @return list<Note>
     */
    public function writtenBy(string $author, int $limit, ?string $after = null): array;

    /**
     * Removes every note a participant wrote.
     *
     * @return int how many were removed
     */
    public function removeByAuthor(string $author): int;
}

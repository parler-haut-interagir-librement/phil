<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Tests\Unit\Fixture;

use Override;
use Phil\MentoringBundle\Domain\Contract\NoteRepositoryInterface;
use Phil\MentoringBundle\Domain\Model\Mentorship;
use Phil\MentoringBundle\Domain\Model\Note;

final class InMemoryNotes implements NoteRepositoryInterface
{
    /** @var list<Note> */
    public array $notes = [];

    /** @var list<int> the limits `readBy()` was given */
    public array $limits = [];

    #[Override]
    public function save(Note $note): void
    {
        $this->notes[] = $note;
    }

    #[Override]
    public function readBy(Mentorship $mentorship, string $participant, int $limit): array
    {
        $this->limits[] = $limit;
        $notes = array_filter($this->notes, static fn (Note $note): bool => $note->mentorship() === $mentorship && $note->isReadBy($participant));

        return \array_slice(array_reverse(array_values($notes)), 0, $limit);
    }

    #[Override]
    public function writtenBy(string $author, int $limit, ?string $after = null): array
    {
        $notes = array_filter($this->notes, static fn (Note $note): bool => $note->author() === $author && $note->id > ($after ?? ''));
        usort($notes, static fn (Note $one, Note $other): int => $one->id <=> $other->id);

        return \array_slice($notes, 0, $limit);
    }

    #[Override]
    public function removeByAuthor(string $author): int
    {
        $before = \count($this->notes);
        $this->notes = array_values(array_filter($this->notes, static fn (Note $note): bool => $note->author() !== $author));

        return $before - \count($this->notes);
    }
}

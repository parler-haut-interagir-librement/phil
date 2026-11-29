<?php

declare(strict_types=1);

namespace Phil\MentoringBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\MentoringBundle\Domain\Exception\InvalidMentoring;
use Phil\MentoringBundle\Domain\Status\Visibility;
use Symfony\Component\Uid\Uuid;

/**
 * A note one person of a mentorship writes: shared with the other, or kept for themselves. A private note is read by
 * its author alone, never by the other person nor through the events.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_mentoring_note_mentorship', columns: ['mentorship', 'created_at'])]
#[ORM\Index(name: 'phil_mentoring_note_author', columns: ['author'])]
final class Note
{
    public const string TABLE = 'phil_mentoring_note';

    /** The longest note, in characters. */
    public const int BODY_LENGTH = 10_000;

    private function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
        public readonly string $id,
        #[ORM\ManyToOne(targetEntity: Mentorship::class)]
        #[ORM\JoinColumn(name: 'mentorship', nullable: false, onDelete: 'CASCADE')]
        private Mentorship $mentorship,
        #[ORM\Column(name: 'author', length: Participant::LENGTH)]
        private string $author,
        #[ORM\Column(name: 'visibility', length: 8, enumType: Visibility::class)]
        private Visibility $visibility,
        #[ORM\Column(name: 'body', type: 'text')]
        private string $body,
        #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $createdAt,
    ) {
    }

    /**
     * @throws InvalidMentoring when the author is neither person of the mentorship, or the body empty or too long
     */
    public static function write(Mentorship $mentorship, string $author, Visibility $visibility, string $body, DateTimeImmutable $now): self
    {
        if (!$mentorship->involves($author)) {
            throw InvalidMentoring::because('Only the mentor or the mentee writes a note.');
        }

        $body = trim($body);

        if ('' === $body || mb_strlen($body) > self::BODY_LENGTH) {
            throw InvalidMentoring::because(\sprintf('A note has 1 to %d characters.', self::BODY_LENGTH));
        }

        return new self(Uuid::v7()->toRfc4122(), $mentorship, $author, $visibility, $body, $now);
    }

    public function mentorship(): Mentorship
    {
        return $this->mentorship;
    }

    public function author(): string
    {
        return $this->author;
    }

    public function visibility(): Visibility
    {
        return $this->visibility;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    /**
     * Whether the participant reads it: its author always, the other person when it is shared.
     */
    public function isReadBy(string $participant): bool
    {
        return $participant === $this->author || (Visibility::Shared === $this->visibility && $this->mentorship->involves($participant));
    }
}

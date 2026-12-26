<?php

declare(strict_types=1);

namespace Phil\SpeakersBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\SpeakersBundle\Domain\Enum\Refusal;
use Phil\SpeakersBundle\Domain\Exception\InputRefused;
use Phil\SpeakersBundle\Domain\Text;

/**
 * What an attendee thought of a talk: a rating from 1 to 5, a comment, and a signature only if they typed one. Who gave
 * it is kept as a keyed hash that differs from one talk to the next: enough to change or erase one's own feedback, not
 * to read a name in the table.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\UniqueConstraint(name: 'phil_speakers_feedback_once', columns: ['talk_id', 'author'])]
#[ORM\Index(name: 'phil_speakers_feedback_author', columns: ['author'])]
final class Feedback
{
    public const string TABLE = 'phil_speakers_feedback';

    public const int MAX_COMMENT = 2000;

    #[ORM\Column(name: 'rating', type: 'smallint')]
    private int $rating;

    #[ORM\Column(name: 'comment', type: 'text', nullable: true)]
    private ?string $comment = null;

    #[ORM\Column(name: 'signature', length: Text::MAX_NAME, nullable: true)]
    private ?string $signature = null;

    #[ORM\Column(name: 'given_at', type: 'datetime_utc_immutable')]
    private DateTimeImmutable $givenAt;

    /**
     * @throws InputRefused
     */
    public function __construct(
        #[ORM\Id]
        #[ORM\Column(name: 'id', length: 36, options: ['fixed' => true])]
        public readonly string $id,
        #[ORM\Column(name: 'talk_id', length: 36, options: ['fixed' => true])]
        public readonly string $talk,
        #[ORM\Column(name: 'author', length: 64, options: ['fixed' => true])]
        public readonly string $author,
        int $rating,
        ?string $comment,
        ?string $signature,
        DateTimeImmutable $now,
    ) {
        $this->change($rating, $comment, $signature, $now);
    }

    /**
     * @throws InputRefused when the rating is not from 1 to 5, or a text is past its bound
     */
    public function change(int $rating, ?string $comment, ?string $signature, DateTimeImmutable $now): void
    {
        if ($rating < 1 || $rating > 5) {
            throw InputRefused::because(Refusal::Rating);
        }

        $text = Text::optionalText($comment, self::MAX_COMMENT);
        $this->signature = Text::optionalLine($signature, Text::MAX_NAME);
        $this->comment = $text;
        $this->rating = $rating;
        $this->givenAt = Text::utc($now);
    }

    public function rating(): int
    {
        return $this->rating;
    }

    public function comment(): ?string
    {
        return $this->comment;
    }

    /**
     * The name the attendee chose to sign with, `null` for anonymous feedback, the default.
     */
    public function signature(): ?string
    {
        return $this->signature;
    }

    public function givenAt(): DateTimeImmutable
    {
        return $this->givenAt;
    }
}

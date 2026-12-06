<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\IdeasBundle\Domain\Enum\ConsultationBallot;
use Phil\IdeasBundle\Domain\Exception\InvalidIdea;
use Phil\IdeasBundle\Domain\Identifier;
use Phil\IdeasBundle\Domain\ValueObject\ConsultationResult;

/**
 * A choice among 2 to 20 ideas of a board, put to a poll: the poll's identifier, the question, the ideas, the kind of
 * ballot, who opened it and when it closes. Its result is kept once, when it closes, and never changes after.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_ideas_consultation_board', columns: ['board', 'closed_at'])]
#[ORM\Index(name: 'phil_ideas_consultation_due', columns: ['closed_at', 'closes_at'])]
final class Consultation
{
    public const string TABLE = 'phil_ideas_consultation';

    /** The fewest ideas a consultation offers. */
    public const int MIN_IDEAS = 2;

    /** The most ideas a consultation offers. */
    public const int MAX_IDEAS = 20;

    /** The longest identifier of a poll. */
    public const int MAX_POLL_LENGTH = 64;

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 26, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'board', length: Identifier::MAX_BOARD_LENGTH)]
    private string $board;

    #[ORM\Column(name: 'poll_id', length: self::MAX_POLL_LENGTH)]
    private string $pollId;

    #[ORM\Column(name: 'question', length: Identifier::MAX_QUESTION_LENGTH)]
    private string $question;

    /** @var list<string> */
    #[ORM\Column(name: 'ideas', type: 'json')]
    private array $ideas;

    #[ORM\Column(name: 'ballot', length: 16)]
    private string $ballot;

    #[ORM\Column(name: 'opened_by', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $openedBy;

    #[ORM\Column(name: 'closed_at', type: 'datetime_utc_immutable', nullable: true)]
    private ?DateTimeImmutable $closedAt = null;

    #[ORM\Column(name: 'closed_by', length: Identifier::MAX_MEMBER_LENGTH, nullable: true)]
    private ?string $closedBy = null;

    /** @var ?array{ballots: int, standings: list<array{idea: string, score: int, place: int}>} */
    #[ORM\Column(name: 'result', type: 'json', nullable: true)]
    private ?array $result = null;

    /**
     * @param list<string> $ideas the identifiers of the ideas offered, without repeats
     */
    public function __construct(
        string $id,
        string $board,
        string $pollId,
        string $question,
        array $ideas,
        ConsultationBallot $ballot,
        string $openedBy,
        #[ORM\Column(name: 'opened_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $openedAt,
        #[ORM\Column(name: 'closes_at', type: 'datetime_utc_immutable', nullable: true)]
        private ?DateTimeImmutable $closesAt = null,
    ) {
        if ('' === $pollId || \strlen($pollId) > self::MAX_POLL_LENGTH) {
            throw InvalidIdea::because(\sprintf('The identifier of a poll is 1 to %d bytes.', self::MAX_POLL_LENGTH));
        }

        $this->id = Identifier::id($id, 'consultation');
        $this->board = Identifier::board($board);
        $this->pollId = $pollId;
        $this->question = Identifier::question($question);
        $this->ideas = self::ideas($ideas);
        $this->ballot = $ballot->value;
        $this->openedBy = Identifier::member($openedBy);

        if ($closesAt instanceof DateTimeImmutable && $closesAt <= $openedAt) {
            throw InvalidIdea::because('A consultation closes after it opens.');
        }
    }

    /**
     * The identifiers of the ideas of a consultation: 2 to 20 ULIDs, without repeats, in the order given.
     *
     * @param list<string> $ideas
     *
     * @return list<string>
     */
    public static function ideas(array $ideas): array
    {
        $kept = [];

        foreach ($ideas as $idea) {
            $idea = Identifier::id($idea, 'idea');
            $kept[$idea] = $idea;
        }

        if (\count($kept) < self::MIN_IDEAS || \count($kept) > self::MAX_IDEAS) {
            throw InvalidIdea::because(\sprintf('A consultation offers %d to %d different ideas.', self::MIN_IDEAS, self::MAX_IDEAS));
        }

        return array_values($kept);
    }

    /**
     * Keeps the result and the instant of the closing, once: a consultation already closed keeps the first.
     */
    public function close(ConsultationResult $result, ?string $closedBy, DateTimeImmutable $at): bool
    {
        if ($this->closedAt instanceof DateTimeImmutable) {
            return false;
        }

        $this->result = $result->toArray();
        $this->closedBy = null === $closedBy ? null : Identifier::member($closedBy);
        $this->closedAt = $at;

        return true;
    }

    /**
     * Gives the consultation of an erased member to a stand-in, and returns how many of its fields changed.
     */
    public function forget(string $member, string $replacement): int
    {
        $changed = 0;

        if ($this->openedBy === $member) {
            $this->openedBy = Identifier::member($replacement);
            ++$changed;
        }

        if ($this->closedBy === $member) {
            $this->closedBy = Identifier::member($replacement);
            ++$changed;
        }

        return $changed;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function board(): string
    {
        return $this->board;
    }

    public function pollId(): string
    {
        return $this->pollId;
    }

    public function question(): string
    {
        return $this->question;
    }

    /**
     * @return list<string>
     */
    public function ideaIds(): array
    {
        return $this->ideas;
    }

    public function includes(string $ideaId): bool
    {
        return \in_array($ideaId, $this->ideas, true);
    }

    public function ballot(): ConsultationBallot
    {
        return ConsultationBallot::from($this->ballot);
    }

    public function openedBy(): string
    {
        return $this->openedBy;
    }

    public function openedAt(): DateTimeImmutable
    {
        return $this->openedAt;
    }

    public function closesAt(): ?DateTimeImmutable
    {
        return $this->closesAt;
    }

    public function closedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function closedBy(): ?string
    {
        return $this->closedBy;
    }

    public function isOpen(): bool
    {
        return !$this->closedAt instanceof DateTimeImmutable;
    }

    /**
     * The result kept at the closing, null while the consultation is open.
     */
    public function result(): ?ConsultationResult
    {
        return null === $this->result ? null : ConsultationResult::fromArray($this->result);
    }
}

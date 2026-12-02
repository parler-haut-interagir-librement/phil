<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\QaBundle\Domain\Enum\CloseReason;
use Phil\QaBundle\Domain\Identifier;
use Phil\Ranking\Entry;

/**
 * A question of a section. It keeps its identifier, section, author and publication; its title and body change by
 * `revise()`, its counts by the services that count votes and answers, its accepted answer by `accept()`, its closing
 * by `close()` and `reopen()`. The Hot key of phil/ranking is stored with the instant it was computed at and the
 * instant after which it stays zero, so that a batch refreshes only the keys still decaying.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_qa_question_newest', columns: ['section', 'created_at'])]
#[ORM\Index(name: 'phil_qa_question_active', columns: ['section', 'last_activity_at'])]
#[ORM\Index(name: 'phil_qa_question_hot', columns: ['section', 'hot_key'])]
#[ORM\Index(name: 'phil_qa_question_author', columns: ['author'])]
#[ORM\Index(name: 'phil_qa_question_refresh', columns: ['key_refreshed_at'])]
final class Question
{
    public const string TABLE = 'phil_qa_question';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 26, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'section', length: Identifier::MAX_SECTION_LENGTH)]
    private string $section;

    #[ORM\Column(name: 'author', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $author;

    #[ORM\Column(name: 'title', length: Identifier::MAX_TITLE_LENGTH)]
    private string $title;

    #[ORM\Column(name: 'body', type: 'text')]
    private string $body;

    #[ORM\Column(name: 'edited_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $editedAt = null;

    #[ORM\Column(name: 'last_activity_at', type: 'datetime_immutable')]
    private DateTimeImmutable $lastActivityAt;

    #[ORM\Column(name: 'upvotes', type: 'integer')]
    private int $upvotes = 0;

    #[ORM\Column(name: 'answer_count', type: 'integer')]
    private int $answerCount = 0;

    #[ORM\Column(name: 'accepted_answer_id', length: 26, nullable: true, options: ['fixed' => true])]
    private ?string $acceptedAnswerId = null;

    #[ORM\Column(name: 'accepted_by', length: Identifier::MAX_MEMBER_LENGTH, nullable: true)]
    private ?string $acceptedBy = null;

    #[ORM\Column(name: 'close_reason', length: 16, nullable: true)]
    private ?string $closeReason = null;

    #[ORM\Column(name: 'closed_by', length: Identifier::MAX_MEMBER_LENGTH, nullable: true)]
    private ?string $closedBy = null;

    #[ORM\Column(name: 'closed_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $closedAt = null;

    #[ORM\Column(name: 'duplicate_of', length: 26, nullable: true, options: ['fixed' => true])]
    private ?string $duplicateOf = null;

    #[ORM\Column(name: 'reminded_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $remindedAt = null;

    #[ORM\Column(name: 'hot_key', type: 'float')]
    private float $hotKey = 0.0;

    #[ORM\Column(name: 'key_refreshed_at', type: 'datetime_immutable')]
    private DateTimeImmutable $keyRefreshedAt;

    #[ORM\Column(name: 'key_refresh_until', type: 'datetime_immutable')]
    private DateTimeImmutable $keyRefreshUntil;

    public function __construct(string $id, string $section, string $author, string $title, string $body, #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
        private DateTimeImmutable $createdAt)
    {
        $this->id = Identifier::id($id, 'question');
        $this->section = Identifier::section($section);
        $this->author = Identifier::member($author);
        $this->title = Identifier::title($title);
        $this->body = Identifier::body($body);
        $this->lastActivityAt = $this->createdAt;
        $this->keyRefreshedAt = $this->createdAt;
        $this->keyRefreshUntil = $this->createdAt;
    }

    public function revise(string $title, string $body, DateTimeImmutable $at): void
    {
        $this->title = Identifier::title($title);
        $this->body = Identifier::body($body);
        $this->editedAt = $at;
    }

    /**
     * Counts the answers again; a new answer is the latest activity.
     */
    public function countAnswers(int $answers, ?DateTimeImmutable $answeredAt = null): void
    {
        $this->answerCount = max(0, $answers);

        if ($answeredAt instanceof DateTimeImmutable && $answeredAt > $this->lastActivityAt) {
            $this->lastActivityAt = $answeredAt;
        }
    }

    public function countVotes(int $upvotes): void
    {
        $this->upvotes = max(0, $upvotes);
    }

    public function accept(string $answerId, string $by): void
    {
        $this->acceptedAnswerId = Identifier::id($answerId, 'answer');
        $this->acceptedBy = Identifier::member($by);
    }

    public function unaccept(): void
    {
        $this->acceptedAnswerId = null;
        $this->acceptedBy = null;
    }

    public function close(CloseReason $reason, string $by, DateTimeImmutable $at, ?string $duplicateOf = null): void
    {
        $this->closeReason = $reason->value;
        $this->closedBy = Identifier::member($by);
        $this->closedAt = $at;
        $this->duplicateOf = null === $duplicateOf ? null : Identifier::id($duplicateOf, 'question');
    }

    public function reopen(): void
    {
        $this->closeReason = null;
        $this->closedBy = null;
        $this->closedAt = null;
        $this->duplicateOf = null;
    }

    public function remind(DateTimeImmutable $at): void
    {
        $this->remindedAt = $at;
    }

    /**
     * Stores the Hot key computed at an instant, and the instant after which it stays zero.
     */
    public function rekey(float $hotKey, DateTimeImmutable $refreshedAt, DateTimeImmutable $refreshUntil): void
    {
        $this->hotKey = $hotKey;
        $this->keyRefreshedAt = $refreshedAt;
        $this->keyRefreshUntil = $refreshUntil;
    }

    /**
     * Gives what an erased member did on the question — writing it, accepting its answer, closing it — to a stand-in,
     * and tells whether they wrote it.
     */
    public function forget(string $member, string $replacement): bool
    {
        $replacement = Identifier::member($replacement);

        if ($this->acceptedBy === $member) {
            $this->acceptedBy = $replacement;
        }

        if ($this->closedBy === $member) {
            $this->closedBy = $replacement;
        }

        if ($this->author !== $member) {
            return false;
        }

        $this->author = $replacement;

        return true;
    }

    /**
     * What phil/ranking reads of the question: its votes, its publication and its latest answer. No votes against.
     */
    public function entry(): Entry
    {
        return new Entry($this->id, $this->upvotes, 0, $this->createdAt, $this->lastActivityAt);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function section(): string
    {
        return $this->section;
    }

    public function author(): string
    {
        return $this->author;
    }

    public function title(): string
    {
        return $this->title;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }

    public function editedAt(): ?DateTimeImmutable
    {
        return $this->editedAt;
    }

    public function lastActivityAt(): DateTimeImmutable
    {
        return $this->lastActivityAt;
    }

    public function upvotes(): int
    {
        return $this->upvotes;
    }

    public function answerCount(): int
    {
        return $this->answerCount;
    }

    public function acceptedAnswerId(): ?string
    {
        return $this->acceptedAnswerId;
    }

    public function acceptedBy(): ?string
    {
        return $this->acceptedBy;
    }

    public function isClosed(): bool
    {
        return null !== $this->closeReason;
    }

    public function closeReason(): ?CloseReason
    {
        return null === $this->closeReason ? null : CloseReason::from($this->closeReason);
    }

    public function closedBy(): ?string
    {
        return $this->closedBy;
    }

    public function closedAt(): ?DateTimeImmutable
    {
        return $this->closedAt;
    }

    public function duplicateOf(): ?string
    {
        return $this->duplicateOf;
    }

    public function remindedAt(): ?DateTimeImmutable
    {
        return $this->remindedAt;
    }

    public function hotKey(): float
    {
        return $this->hotKey;
    }

    public function keyRefreshedAt(): DateTimeImmutable
    {
        return $this->keyRefreshedAt;
    }

    public function keyRefreshUntil(): DateTimeImmutable
    {
        return $this->keyRefreshUntil;
    }
}

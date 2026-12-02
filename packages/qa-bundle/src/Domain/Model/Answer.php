<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\QaBundle\Domain\Identifier;
use Phil\Ranking\Entry;

/**
 * An answer to a question. Whether it is accepted is kept by the question, which names at most one answer.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_qa_answer_question', columns: ['question_id', 'created_at'])]
#[ORM\Index(name: 'phil_qa_answer_author', columns: ['author'])]
final class Answer
{
    public const string TABLE = 'phil_qa_answer';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 26, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'question_id', length: 26, options: ['fixed' => true])]
    private string $questionId;

    #[ORM\Column(name: 'author', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $author;

    #[ORM\Column(name: 'body', type: 'text')]
    private string $body;

    #[ORM\Column(name: 'edited_at', type: 'datetime_immutable', nullable: true)]
    private ?DateTimeImmutable $editedAt = null;

    #[ORM\Column(name: 'upvotes', type: 'integer')]
    private int $upvotes = 0;

    public function __construct(string $id, string $questionId, string $author, string $body, #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
        private DateTimeImmutable $createdAt)
    {
        $this->id = Identifier::id($id, 'answer');
        $this->questionId = Identifier::id($questionId, 'question');
        $this->author = Identifier::member($author);
        $this->body = Identifier::body($body);
    }

    public function revise(string $body, DateTimeImmutable $at): void
    {
        $this->body = Identifier::body($body);
        $this->editedAt = $at;
    }

    public function countVotes(int $upvotes): void
    {
        $this->upvotes = max(0, $upvotes);
    }

    /**
     * Gives the answer to the stand-in of an erased account.
     */
    public function forgetAuthor(string $replacement): void
    {
        $this->author = Identifier::member($replacement);
    }

    /**
     * What phil/ranking reads of the answer: its votes and its publication. No votes against.
     */
    public function entry(): Entry
    {
        return new Entry($this->id, $this->upvotes, 0, $this->createdAt);
    }

    public function id(): string
    {
        return $this->id;
    }

    public function questionId(): string
    {
        return $this->questionId;
    }

    public function author(): string
    {
        return $this->author;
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

    public function upvotes(): int
    {
        return $this->upvotes;
    }
}

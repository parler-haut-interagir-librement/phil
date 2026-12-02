<?php

declare(strict_types=1);

namespace Phil\QaBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\QaBundle\Domain\Enum\PostKind;
use Phil\QaBundle\Domain\Identifier;

/**
 * One member's vote for a question or an answer: at most one per member and post, never against.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_qa_vote_voter', columns: ['voter'])]
#[ORM\Index(name: 'phil_qa_vote_question', columns: ['question_id'])]
final class Vote
{
    public const string TABLE = 'phil_qa_vote';

    #[ORM\Id]
    #[ORM\Column(name: 'post_id', length: 26, options: ['fixed' => true])]
    private string $postId;

    #[ORM\Id]
    #[ORM\Column(name: 'voter', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $voter;

    #[ORM\Column(name: 'post_kind', length: 8)]
    private string $postKind;

    #[ORM\Column(name: 'question_id', length: 26, options: ['fixed' => true])]
    private string $questionId;

    public function __construct(string $postId, PostKind $postKind, string $questionId, string $voter, #[ORM\Column(name: 'created_at', type: 'datetime_immutable')]
        private DateTimeImmutable $createdAt)
    {
        $this->postId = Identifier::id($postId, $postKind->value);
        $this->postKind = $postKind->value;
        $this->questionId = Identifier::id($questionId, 'question');
        $this->voter = Identifier::member($voter);
    }

    public function postId(): string
    {
        return $this->postId;
    }

    public function postKind(): PostKind
    {
        return PostKind::from($this->postKind);
    }

    public function questionId(): string
    {
        return $this->questionId;
    }

    public function voter(): string
    {
        return $this->voter;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}

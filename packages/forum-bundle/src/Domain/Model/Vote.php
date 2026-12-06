<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\ForumBundle\Domain\Identifier;

/**
 * One member's vote for a thread or a reply: at most one per member and subject, never against. The subject is the
 * thread itself when it is the thread's identifier.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_forum_vote_voter', columns: ['voter'])]
#[ORM\Index(name: 'phil_forum_vote_thread', columns: ['thread_id'])]
final class Vote
{
    public const string TABLE = 'phil_forum_vote';

    #[ORM\Id]
    #[ORM\Column(name: 'subject_id', length: 26, options: ['fixed' => true])]
    private string $subjectId;

    #[ORM\Id]
    #[ORM\Column(name: 'voter', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $voter;

    #[ORM\Column(name: 'thread_id', length: 26, options: ['fixed' => true])]
    private string $threadId;

    public function __construct(string $subjectId, string $threadId, string $voter, #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $createdAt)
    {
        $this->subjectId = Identifier::id($subjectId, 'post');
        $this->threadId = Identifier::id($threadId, 'thread');
        $this->voter = Identifier::member($voter);
    }

    public function subjectId(): string
    {
        return $this->subjectId;
    }

    public function threadId(): string
    {
        return $this->threadId;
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

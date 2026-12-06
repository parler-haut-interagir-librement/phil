<?php

declare(strict_types=1);

namespace Phil\ForumBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\ForumBundle\Domain\Identifier;

/**
 * Where a member stopped reading a thread: one mark per member and thread, never one per post. What came after it is
 * unread.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_forum_read_member', columns: ['member'])]
final class ReadMark
{
    public const string TABLE = 'phil_forum_read_mark';

    #[ORM\Id]
    #[ORM\Column(name: 'thread_id', length: 26, options: ['fixed' => true])]
    private string $threadId;

    #[ORM\Id]
    #[ORM\Column(name: 'member', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $member;

    public function __construct(string $threadId, string $member, #[ORM\Column(name: 'read_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $readAt)
    {
        $this->threadId = Identifier::id($threadId, 'thread');
        $this->member = Identifier::member($member);
    }

    /**
     * Moves the mark forward; never back.
     */
    public function readUntil(DateTimeImmutable $at): void
    {
        if ($at > $this->readAt) {
            $this->readAt = $at;
        }
    }

    public function threadId(): string
    {
        return $this->threadId;
    }

    public function member(): string
    {
        return $this->member;
    }

    public function readAt(): DateTimeImmutable
    {
        return $this->readAt;
    }
}

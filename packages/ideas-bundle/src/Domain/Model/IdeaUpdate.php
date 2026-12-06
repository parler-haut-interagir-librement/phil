<?php

declare(strict_types=1);

namespace Phil\IdeasBundle\Domain\Model;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Phil\IdeasBundle\Domain\Enum\IdeaStatus;
use Phil\IdeasBundle\Domain\Exception\InvalidIdea;
use Phil\IdeasBundle\Domain\Identifier;

/**
 * One entry of the public history of an idea: a change of status, with its reason when one was given, or a response
 * that left the status as it was. Who made it is kept, and given to the stand-in when that member is erased.
 */
#[ORM\Entity]
#[ORM\Table(name: self::TABLE)]
#[ORM\Index(name: 'phil_ideas_update_idea', columns: ['idea_id', 'created_at'])]
#[ORM\Index(name: 'phil_ideas_update_author', columns: ['author'])]
final class IdeaUpdate
{
    public const string TABLE = 'phil_ideas_update';

    #[ORM\Id]
    #[ORM\Column(name: 'id', length: 26, options: ['fixed' => true])]
    private string $id;

    #[ORM\Column(name: 'idea_id', length: 26, options: ['fixed' => true])]
    private string $ideaId;

    #[ORM\Column(name: 'author', length: Identifier::MAX_MEMBER_LENGTH)]
    private string $author;

    #[ORM\Column(name: 'from_status', length: 16, nullable: true)]
    private ?string $fromStatus;

    #[ORM\Column(name: 'to_status', length: 16, nullable: true)]
    private ?string $toStatus;

    #[ORM\Column(name: 'text', type: 'text', nullable: true)]
    private ?string $text;

    /**
     * @param ?IdeaStatus $from the status before, with $to; both null for a response alone
     * @param ?string     $text the reason of the status, or the response; required without a change of status
     */
    public function __construct(
        string $id,
        string $ideaId,
        string $author,
        ?IdeaStatus $from,
        ?IdeaStatus $to,
        ?string $text,
        #[ORM\Column(name: 'created_at', type: 'datetime_utc_immutable')]
        private DateTimeImmutable $createdAt,
    ) {
        if ((!$from instanceof IdeaStatus) !== (!$to instanceof IdeaStatus)) {
            throw InvalidIdea::because('A change of status names the status before and the status after.');
        }

        if (!$to instanceof IdeaStatus && null === $text) {
            throw InvalidIdea::because('An update changes the status, responds, or both.');
        }

        $this->id = Identifier::id($id, 'update');
        $this->ideaId = Identifier::id($ideaId, 'idea');
        $this->author = Identifier::member($author);
        $this->fromStatus = $from?->value;
        $this->toStatus = $to?->value;
        $this->text = null === $text ? null : Identifier::response($text);
    }

    /**
     * Gives the update of an erased member to a stand-in, and returns 1 when they made it, 0 otherwise.
     */
    public function forget(string $member, string $replacement): int
    {
        if ($this->author !== $member) {
            return 0;
        }

        $this->author = Identifier::member($replacement);

        return 1;
    }

    public function id(): string
    {
        return $this->id;
    }

    public function ideaId(): string
    {
        return $this->ideaId;
    }

    public function author(): string
    {
        return $this->author;
    }

    public function from(): ?IdeaStatus
    {
        return null === $this->fromStatus ? null : IdeaStatus::from($this->fromStatus);
    }

    public function to(): ?IdeaStatus
    {
        return null === $this->toStatus ? null : IdeaStatus::from($this->toStatus);
    }

    public function text(): ?string
    {
        return $this->text;
    }

    public function createdAt(): DateTimeImmutable
    {
        return $this->createdAt;
    }
}
